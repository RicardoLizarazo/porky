<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventorySyncIssue;
use App\Models\Order;
use App\Models\OrderDetail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Descuenta/repone inventario físico al vender o revertir productos en el
 * POS. Regla de negocio no negociable: nunca debe frenar una venta — todo
 * error interno se registra en el log y se ignora silenciosamente.
 */
class SalesInventorySync
{
    /**
     * Ajusta el stock del producto de inventario vinculado a $detail->product.
     * $delta positivo = unidades vendidas (resta stock); negativo = unidades
     * devueltas al pedido (repone stock).
     */
    public function adjustProductStock(OrderDetail $detail, int $delta): void
    {
        if ($delta === 0) {
            return;
        }

        try {
            $product = $detail->product;

            if (!$product) {
                if ($delta > 0) {
                    $this->recordSyncIssue($detail);
                }
                return;
            }

            // Producto de reventa (cerveza, gaseosa): 1 unidad de inventario por unidad vendida.
            if ($product->inventory_item_id) {
                $this->applyItemDelta($product->inventory_item_id, $detail, $delta);
                return;
            }

            // Plato preparado con ficha técnica: cada ingrediente se descuenta
            // proporcional a la cantidad vendida. Una picada modificada descuenta
            // el contenido con el que se armó, no el de la ficha.
            $recipe = $detail->components()->with('inventoryItem.itemUnits')->get();

            if ($recipe->isEmpty()) {
                $recipe = $product->recipeIngredients()->with('inventoryItem.itemUnits')->get();
            }

            if ($recipe->isEmpty()) {
                if ($delta > 0) {
                    $this->recordSyncIssue($detail);
                }
                return;
            }

            $hasInvalidUnit = false;

            DB::transaction(function () use ($recipe, $detail, $delta, &$hasInvalidUnit) {
                foreach ($recipe as $line) {
                    // Valor cambiado en el POS: los gramos salen del valor vendido.
                    $valueQuantity = $this->valueRuleQuantity($detail, $line->inventory_item_id);

                    if ($valueQuantity !== null) {
                        $this->applyDiffForReference(
                            $line->inventory_item_id,
                            OrderDetail::class,
                            $detail->id,
                            -$valueQuantity * $detail->quantity
                        );

                        continue;
                    }

                    // Una unidad sin configurar sólo deja por fuera su ingrediente:
                    // los demás se descuentan y el caso queda en Pendientes.
                    try {
                        $factor = $line->inventoryItem->factorToBase($line->unit_id);
                    } catch (\InvalidArgumentException $e) {
                        $hasInvalidUnit = true;

                        Log::warning('SalesInventorySync: ficha técnica con unidad sin configurar', [
                            'product_id' => $detail->product_id,
                            'inventory_item_id' => $line->inventory_item_id,
                            'unit_id' => $line->unit_id,
                        ]);

                        continue;
                    }

                    $this->applyItemDelta($line->inventory_item_id, $detail, $delta * $line->quantity * $factor);
                }
            });

            if ($hasInvalidUnit && $delta > 0) {
                $this->recordSyncIssue($detail, InventorySyncIssue::REASON_INVALID_RECIPE_UNIT);
            }
        } catch (\Throwable $e) {
            Log::error('SalesInventorySync::adjustProductStock falló', [
                'order_detail_id' => $detail->id,
                'delta' => $delta,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Al cambiar el valor de una línea, deja el insumo con regla de valor
     * (config inventory.value_rules) descontado según el valor nuevo; si volvió
     * al precio normal, según la ficha técnica. Sólo aplica la diferencia.
     */
    public function syncManualPrice(OrderDetail $detail): void
    {
        try {
            $rule = config("inventory.value_rules.{$detail->product_id}");

            // Lo que nunca se descontó (pedido anterior al inventario) sigue igual.
            if (!$rule || !$this->hasSaleMovements(OrderDetail::class, $detail->id)) {
                return;
            }

            $itemId = $rule['inventory_item_id'];
            $perUnit = $this->valueRuleQuantity($detail, $itemId);

            if ($perUnit === null) {
                $lines = $detail->product?->recipeIngredients()
                    ->where('inventory_item_id', $itemId)
                    ->with('inventoryItem.itemUnits')
                    ->get();

                if (!$lines || $lines->isEmpty()) {
                    return;
                }

                $perUnit = $lines->sum(fn ($line) => $line->quantity * $line->inventoryItem->factorToBase($line->unit_id));
            }

            DB::transaction(fn () => $this->applyDiffForReference(
                $itemId,
                OrderDetail::class,
                $detail->id,
                -$perUnit * $detail->quantity
            ));
        } catch (\Throwable $e) {
            Log::error('SalesInventorySync::syncManualPrice falló', [
                'order_detail_id' => $detail->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Cantidad por unidad vendida (unidad base) según el valor cambiado, o null
     * si no aplica: sin regla, valor sin cambiar o cortesía (valor 0).
     */
    private function valueRuleQuantity(OrderDetail $detail, int $itemId): ?float
    {
        $rule = config("inventory.value_rules.{$detail->product_id}");
        $value = (float) $detail->manual_price;

        if (!$rule || $rule['inventory_item_id'] !== $itemId || $value <= 0
            || abs($value - (float) $detail->price) < 0.01) {
            return null;
        }

        return $value * $rule['quantity'] / $rule['value'];
    }

    /**
     * Aplica un delta (en unidad base del ítem, con signo según se pase) de
     * inventario referenciado a un OrderDetail: bloquea el ítem, actualiza
     * stock y deja el movimiento de venta/reversión correspondiente.
     */
    private function applyItemDelta(int $itemId, OrderDetail $detail, float $delta): void
    {
        if (abs($delta) < 0.0000001) {
            return;
        }

        DB::transaction(function () use ($itemId, $detail, $delta) {
            $item = InventoryItem::whereKey($itemId)->lockForUpdate()->first();

            if (!$item) {
                return;
            }

            $signedQuantity = -$delta;
            $newStock = $item->stock + $signedQuantity;

            $item->update(['stock' => $newStock]);

            InventoryMovement::create([
                'inventory_item_id' => $item->id,
                'type' => $delta > 0
                    ? InventoryMovement::TYPE_SALE_OUT
                    : InventoryMovement::TYPE_SALE_REVERSAL_IN,
                'quantity' => $signedQuantity,
                'unit_cost' => $item->average_cost,
                'balance_after' => $newStock,
                'reference_id' => $detail->id,
                'reference_type' => OrderDetail::class,
                'created_by' => Auth::id(),
            ]);
        });
    }

    /**
     * Sincroniza el descuento de empaque de una línea de mesa/vitrina contra
     * la cantidad marcada manualmente (EMPAQUE=N), sin doble conteo: aplica
     * sólo la diferencia entre lo ya descontado y $newPackagingQty.
     */
    public function syncLinePackaging(OrderDetail $detail, int $newPackagingQty): void
    {
        try {
            $packagingItems = InventoryItem::defaultPackaging()->get();

            if ($packagingItems->isEmpty()) {
                return;
            }

            DB::transaction(function () use ($packagingItems, $detail, $newPackagingQty) {
                foreach ($packagingItems as $packagingItem) {
                    $this->applyDiffForReference(
                        $packagingItem->id,
                        OrderDetail::class,
                        $detail->id,
                        -$newPackagingQty
                    );
                }
            });
        } catch (\Throwable $e) {
            Log::error('SalesInventorySync::syncLinePackaging falló', [
                'order_detail_id' => $detail->id,
                'new_packaging_qty' => $newPackagingQty,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Descuenta una sola vez el empaque de todo un pedido a domicilio
     * (icopor/bolsa por cada unidad vendida), referenciado al pedido.
     */
    public function applyDomicilioPackaging(Order $order): void
    {
        try {
            $totalQty = (int) $order->details->sum('quantity');

            if ($totalQty <= 0) {
                return;
            }

            $packagingItems = InventoryItem::defaultPackaging()->get();

            if ($packagingItems->isEmpty()) {
                return;
            }

            DB::transaction(function () use ($packagingItems, $order, $totalQty) {
                foreach ($packagingItems as $packagingItem) {
                    $this->applyDiffForReference(
                        $packagingItem->id,
                        Order::class,
                        $order->id,
                        -$totalQty
                    );
                }
            });
        } catch (\Throwable $e) {
            Log::error('SalesInventorySync::applyDomicilioPackaging falló', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Revierte por completo (a neto cero) todos los movimientos de venta
     * registrados contra una referencia (OrderDetail u Order). Idempotente:
     * si se llama dos veces, la segunda no encuentra nada que revertir.
     */
    public function reverseAllForReference(string $referenceType, int $referenceId): void
    {
        try {
            DB::transaction(function () use ($referenceType, $referenceId) {
                $itemIds = InventoryMovement::where('reference_type', $referenceType)
                    ->where('reference_id', $referenceId)
                    ->distinct()
                    ->pluck('inventory_item_id');

                foreach ($itemIds as $itemId) {
                    $this->applyDiffForReference($itemId, $referenceType, $referenceId, 0);
                }
            });
        } catch (\Throwable $e) {
            Log::error('SalesInventorySync::reverseAllForReference falló', [
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Conveniencia: revierte todo el inventario descontado por un pedido
     * completo (cada línea + el empaque global de domicilio si aplica).
     */
    public function reverseAllForOrder(Order $order): void
    {
        foreach ($order->details as $detail) {
            $this->reverseAllForReference(OrderDetail::class, $detail->id);
        }

        $this->reverseAllForReference(Order::class, $order->id);
    }

    /**
     * Indica si una referencia ya tuvo descuento de venta (aunque se haya
     * revertido). Sin movimientos = nunca se descontó, por ejemplo un pedido
     * anterior al inventario, y no hay nada que reponer ni volver a descontar.
     */
    public function hasSaleMovements(string $referenceType, int $referenceId): bool
    {
        return $this->saleMovements($referenceType, $referenceId)->exists();
    }

    /**
     * Mantiene el inventario al cambiar el estado de un pedido: cancelar lo
     * repone y reactivar uno cancelado lo vuelve a descontar.
     */
    public function syncOrderStatusChange(Order $order, int $previousStatus, int $newStatus): void
    {
        $wasCancelled = $previousStatus === Order::STATUS_CANCELLED;
        $isCancelled = $newStatus === Order::STATUS_CANCELLED;

        if (!$wasCancelled && $isCancelled) {
            $this->reverseAllForOrder($order->load('details'));
        } elseif ($wasCancelled && !$isCancelled) {
            $this->reapplyForOrder($order->load('details'));
        }
    }

    /**
     * Vuelve a descontar sólo lo que se había descontado y quedó revertido en
     * neto cero. Lo que nunca tuvo movimientos sigue sin descontarse.
     */
    private function reapplyForOrder(Order $order): void
    {
        foreach ($order->details as $detail) {
            $wasReversed = $this->hasSaleMovements(OrderDetail::class, $detail->id)
                && abs((float) $this->saleMovements(OrderDetail::class, $detail->id)->sum('quantity')) < 0.0000001;

            if (!$wasReversed) {
                continue;
            }

            $this->adjustProductStock($detail, (int) $detail->quantity);

            if (preg_match('/EMPAQUE=(\d+)/', $detail->comment ?? '', $matches)) {
                $this->syncLinePackaging($detail, (int) $matches[1]);
            }
        }

        if ($this->hasSaleMovements(Order::class, $order->id)) {
            $this->applyDomicilioPackaging($order);
        }
    }

    private function saleMovements(string $referenceType, int $referenceId)
    {
        return InventoryMovement::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->whereIn('type', [InventoryMovement::TYPE_SALE_OUT, InventoryMovement::TYPE_SALE_REVERSAL_IN]);
    }

    /**
     * Deja el neto de movimientos de un ítem contra una referencia en
     * exactamente $desiredSignedQuantity, creando sólo la diferencia.
     */
    private function applyDiffForReference(int $itemId, string $referenceType, int $referenceId, float $desiredSignedQuantity): void
    {
        $alreadyApplied = (float) InventoryMovement::where('inventory_item_id', $itemId)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->whereIn('type', [InventoryMovement::TYPE_SALE_OUT, InventoryMovement::TYPE_SALE_REVERSAL_IN])
            ->sum('quantity');

        $diff = $desiredSignedQuantity - $alreadyApplied;

        if (abs($diff) < 0.0000001) {
            return;
        }

        $item = InventoryItem::whereKey($itemId)->lockForUpdate()->first();

        if (!$item) {
            return;
        }

        $newStock = $item->stock + $diff;

        $item->update(['stock' => $newStock]);

        InventoryMovement::create([
            'inventory_item_id' => $item->id,
            'type' => $diff < 0
                ? InventoryMovement::TYPE_SALE_OUT
                : InventoryMovement::TYPE_SALE_REVERSAL_IN,
            'quantity' => $diff,
            'unit_cost' => $item->average_cost,
            'balance_after' => $newStock,
            'reference_id' => $referenceId,
            'reference_type' => $referenceType,
            'created_by' => Auth::id(),
        ]);
    }

    private function recordSyncIssue(OrderDetail $detail, string $reason = InventorySyncIssue::REASON_UNLINKED_PRODUCT): void
    {
        $issue = InventorySyncIssue::where('product_id', $detail->product_id)
            ->where('reason', $reason)
            ->pending()
            ->first();

        if ($issue) {
            $issue->increment('occurrences');
            $issue->update([
                'last_order_detail_id' => $detail->id,
                'last_seen_at' => now(),
            ]);

            return;
        }

        InventorySyncIssue::create([
            'product_id' => $detail->product_id,
            'reason' => $reason,
            'occurrences' => 1,
            'last_order_detail_id' => $detail->id,
            'last_seen_at' => now(),
        ]);
    }
}
