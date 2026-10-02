<?php

namespace App\Services\Inventory;

use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryTransformation;
use Illuminate\Support\Facades\DB;

/**
 * Motor común de Desposte y Merma: 1 insumo de origen se transforma en 1 o
 * varias salidas, y el costo total del origen se reparte entre ellas según
 * el valor relativo que se les asigne. Con una sola línea de salida, la
 * fórmula se reduce exactamente al "costo recuperado" de una merma simple.
 */
class InventoryTransformationService
{
    /**
     * @param array{
     *   type: string,
     *   source_inventory_item_id: int,
     *   source_quantity: float,
     *   purchase_id: int|null,
     *   reason: string|null,
     *   event_date: string,
     *   notes: string|null,
     *   created_by: int|null,
     *   outputs: array<int, array{output_inventory_item_id: int, quantity: float, assigned_value: float}>
     * } $data
     */
    public function create(array $data): InventoryTransformation
    {
        return DB::transaction(function () use ($data) {
            $sourceItem = InventoryItem::whereKey($data['source_inventory_item_id'])->lockForUpdate()->first();

            $sourceUnitCost = (float) $sourceItem->average_cost;
            $sourceQuantity = (float) $data['source_quantity'];
            $totalCost = $sourceQuantity * $sourceUnitCost;

            $transformation = InventoryTransformation::create([
                'type' => $data['type'],
                'source_inventory_item_id' => $sourceItem->id,
                'source_quantity' => $sourceQuantity,
                'source_unit_cost' => $sourceUnitCost,
                'total_cost' => $totalCost,
                'purchase_id' => $data['purchase_id'] ?? null,
                'reason' => $data['reason'] ?? null,
                'event_date' => $data['event_date'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $data['created_by'] ?? null,
            ]);

            $newSourceStock = $sourceItem->stock - $sourceQuantity;
            $sourceItem->update(['stock' => $newSourceStock]);

            InventoryMovement::create([
                'inventory_item_id' => $sourceItem->id,
                'type' => InventoryMovement::TYPE_TRANSFORMATION_OUT,
                'quantity' => -$sourceQuantity,
                'unit_cost' => $sourceUnitCost,
                'balance_after' => $newSourceStock,
                'reference_id' => $transformation->id,
                'reference_type' => InventoryTransformation::class,
                'created_by' => $data['created_by'] ?? null,
            ]);

            $weightTotal = collect($data['outputs'])->sum(
                fn ($o) => (float) $o['quantity'] * (float) $o['assigned_value']
            );

            foreach ($data['outputs'] as $output) {
                $quantity = (float) $output['quantity'];
                $assignedValue = (float) $output['assigned_value'];
                $weight = $quantity * $assignedValue;

                $allocatedCost = $weightTotal > 0 ? $totalCost * ($weight / $weightTotal) : 0;
                $unitCost = $quantity > 0 ? $allocatedCost / $quantity : 0;

                $transformation->details()->create([
                    'output_inventory_item_id' => $output['output_inventory_item_id'],
                    'quantity' => $quantity,
                    'assigned_value' => $assignedValue,
                    'allocated_cost' => $allocatedCost,
                    'unit_cost' => $unitCost,
                ]);

                $outputItem = $output['output_inventory_item_id'] == $sourceItem->id
                    ? $sourceItem
                    : InventoryItem::whereKey($output['output_inventory_item_id'])->lockForUpdate()->first();

                $newAverage = $outputItem->applyWeightedAverage($quantity, $unitCost);
                $newStock = $outputItem->stock + $quantity;

                $outputItem->update(['stock' => $newStock, 'average_cost' => $newAverage]);

                InventoryMovement::create([
                    'inventory_item_id' => $outputItem->id,
                    'type' => InventoryMovement::TYPE_TRANSFORMATION_IN,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'balance_after' => $newStock,
                    'reference_id' => $transformation->id,
                    'reference_type' => InventoryTransformation::class,
                    'created_by' => $data['created_by'] ?? null,
                ]);
            }

            return $transformation->load('details.outputItem');
        });
    }

    /**
     * Anula un desposte/merma ya registrado: restituye el insumo de origen y
     * descuenta las salidas que generó, dejando un contra-movimiento trazable
     * en el kardex (igual que una devolución de compra) en vez de borrar o
     * editar el registro original.
     *
     * Solo se puede anular si cada salida generada todavía tiene, como
     * mínimo, el stock que esta transformación produjo — si ya se vendió, se
     * usó en una receta o se volvió a transformar, no hay cómo revertirla
     * sin dejar el inventario en negativo.
     */
    public function reverse(InventoryTransformation $transformation, ?int $voidedBy, ?string $voidReason = null): InventoryTransformation
    {
        return DB::transaction(function () use ($transformation, $voidedBy, $voidReason) {
            $transformation = InventoryTransformation::whereKey($transformation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($transformation->isVoided()) {
                throw new \RuntimeException('Esta transformación ya fue anulada.');
            }

            $details = $transformation->details()->with('outputItem')->get();

            foreach ($details as $detail) {
                $outputItem = InventoryItem::whereKey($detail->output_inventory_item_id)->lockForUpdate()->first();

                if ($outputItem->stock < $detail->quantity) {
                    throw new \RuntimeException(
                        "No se puede anular: \"{$outputItem->name}\" ya tiene menos stock disponible ({$outputItem->stock}) que lo que generó esta transformación ({$detail->quantity}) — probablemente ya se vendió, se usó en una receta o se volvió a transformar."
                    );
                }
            }

            foreach ($details as $detail) {
                $outputItem = InventoryItem::whereKey($detail->output_inventory_item_id)->lockForUpdate()->first();

                $newStock = $outputItem->stock - $detail->quantity;
                $outputItem->update(['stock' => $newStock]);

                InventoryMovement::create([
                    'inventory_item_id' => $outputItem->id,
                    'type' => InventoryMovement::TYPE_TRANSFORMATION_REVERSAL_OUT,
                    'quantity' => -$detail->quantity,
                    'unit_cost' => $detail->unit_cost,
                    'balance_after' => $newStock,
                    'reference_id' => $transformation->id,
                    'reference_type' => InventoryTransformation::class,
                    'created_by' => $voidedBy,
                ]);
            }

            $sourceItem = InventoryItem::whereKey($transformation->source_inventory_item_id)->lockForUpdate()->first();
            $newSourceStock = $sourceItem->stock + $transformation->source_quantity;
            $sourceItem->update(['stock' => $newSourceStock]);

            InventoryMovement::create([
                'inventory_item_id' => $sourceItem->id,
                'type' => InventoryMovement::TYPE_TRANSFORMATION_REVERSAL_IN,
                'quantity' => $transformation->source_quantity,
                'unit_cost' => $transformation->source_unit_cost,
                'balance_after' => $newSourceStock,
                'reference_id' => $transformation->id,
                'reference_type' => InventoryTransformation::class,
                'created_by' => $voidedBy,
            ]);

            $transformation->update([
                'status' => InventoryTransformation::STATUS_VOIDED,
                'voided_at' => now(),
                'voided_by' => $voidedBy,
                'void_reason' => $voidReason,
            ]);

            return $transformation;
        });
    }
}
