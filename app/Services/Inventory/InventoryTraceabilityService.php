<?php

namespace App\Services\Inventory;

use App\Models\BatchRecipeIngredient;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryTransformation;
use App\Models\InventoryWeek;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\ProductionBatch;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\RecipeIngredient;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de sólo lectura para explicar de dónde sale el stock de cada
 * ítem de inventario: resumen por tipo de movimiento, kardex con su documento
 * de origen, regla de descuento configurada y diagnóstico de saldos negativos.
 */
class InventoryTraceabilityService
{
    private const EPSILON = 0.0001;

    /** Agrupa los tipos de movimiento en las columnas del resumen. */
    public const GROUPS = [
        InventoryMovement::TYPE_PURCHASE_IN => 'purchases',
        InventoryMovement::TYPE_PURCHASE_RETURN_OUT => 'purchases',
        InventoryMovement::TYPE_PURCHASE_VOID_OUT => 'purchases',
        InventoryMovement::TYPE_SALE_OUT => 'sales',
        InventoryMovement::TYPE_SALE_REVERSAL_IN => 'sales',
        InventoryMovement::TYPE_TRANSFORMATION_OUT => 'processes',
        InventoryMovement::TYPE_TRANSFORMATION_IN => 'processes',
        InventoryMovement::TYPE_TRANSFORMATION_REVERSAL_OUT => 'processes',
        InventoryMovement::TYPE_TRANSFORMATION_REVERSAL_IN => 'processes',
        InventoryMovement::TYPE_PRODUCTION_OUT => 'processes',
        InventoryMovement::TYPE_PRODUCTION_IN => 'processes',
        InventoryMovement::TYPE_PRODUCTION_REVERSAL_OUT => 'processes',
        InventoryMovement::TYPE_PRODUCTION_REVERSAL_IN => 'processes',
        InventoryMovement::TYPE_WASTE_OUT => 'outputs',
        InventoryMovement::TYPE_EMPLOYEE_CONSUMPTION_OUT => 'outputs',
        InventoryMovement::TYPE_CONSUMPTION_OUT => 'outputs',
        InventoryMovement::TYPE_ADJUSTMENT => 'adjustments',
        InventoryMovement::TYPE_COUNT_ADJUSTMENT => 'adjustments',
    ];

    /** Entradas reales de mercancía (las reversiones no cuentan como entrada). */
    private const ENTRY_TYPES = [
        InventoryMovement::TYPE_PURCHASE_IN,
        InventoryMovement::TYPE_TRANSFORMATION_IN,
        InventoryMovement::TYPE_PRODUCTION_IN,
        InventoryMovement::TYPE_ADJUSTMENT,
        InventoryMovement::TYPE_COUNT_ADJUSTMENT,
    ];

    private const SALE_TYPES = [
        InventoryMovement::TYPE_SALE_OUT,
        InventoryMovement::TYPE_SALE_REVERSAL_IN,
    ];

    /**
     * Una fila por ítem: saldo inicial + movimientos netos del rango = saldo
     * final. Compara además el stock actual contra la suma de todo su kardex.
     */
    public function summary(?Carbon $from = null, ?Carbon $to = null): Collection
    {
        $grouped = fn() => DB::table('inventory_movements')
            ->select('inventory_item_id', 'type')
            ->selectRaw('SUM(quantity) as quantity')
            ->groupBy('inventory_item_id', 'type');

        $history = $grouped()->get()->groupBy('inventory_item_id');

        $opening = $from
            ? $grouped()->where('created_at', '<', $from)->get()->groupBy('inventory_item_id')
            : collect();

        $period = $grouped()
            ->when($from, fn($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn($q) => $q->where('created_at', '<=', $to))
            ->get()
            ->groupBy('inventory_item_id');

        return InventoryItem::with('baseUnit')
            ->orderBy('name')
            ->get()
            ->map(function (InventoryItem $item) use ($history, $opening, $period) {
                $groups = array_fill_keys(['purchases', 'sales', 'processes', 'outputs', 'adjustments'], 0.0);

                foreach ($period->get($item->id, collect()) as $row) {
                    $groups[self::GROUPS[$row->type] ?? 'adjustments'] += (float) $row->quantity;
                }

                $openingBalance = (float) $opening->get($item->id, collect())->sum('quantity');
                $historyBalance = (float) $history->get($item->id, collect())->sum('quantity');
                $stock = (float) $item->stock;
                $difference = $stock - $historyBalance;

                return (object) [
                    'id' => $item->id,
                    'name' => $item->name,
                    'type_label' => $item->type_label,
                    'unit' => $item->baseUnit->abbreviation ?? '',
                    'opening' => $openingBalance,
                    'purchases' => $groups['purchases'],
                    'sales' => $groups['sales'],
                    'processes' => $groups['processes'],
                    'outputs' => $groups['outputs'],
                    'adjustments' => $groups['adjustments'],
                    'closing' => $openingBalance + array_sum($groups),
                    'stock' => $stock,
                    'average_cost' => (float) $item->average_cost,
                    'difference' => abs($difference) < self::EPSILON ? 0.0 : $difference,
                    'has_movements' => $period->has($item->id),
                ];
            })
            ->sort(fn($a, $b) => [$a->stock >= 0, $a->name] <=> [$b->stock >= 0, $b->name])
            ->values();
    }

    public function kardexQuery(int $itemId, ?Carbon $from = null, ?Carbon $to = null): Builder
    {
        return InventoryMovement::with('createdBy')
            ->where('inventory_item_id', $itemId)
            ->when($from, fn($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn($q) => $q->where('created_at', '<=', $to))
            ->orderByDesc('id');
    }

    /**
     * Agrega a cada movimiento su documento de origen legible ("Pedido #12 —
     * Mesa 3") y un aviso sólo si el origen ya no cuadra: línea borrada o pedido
     * cancelado cuyo descuento sigue vigente (neto distinto de cero).
     */
    public function describe(iterable $movements): Collection
    {
        $movements = collect($movements);
        $ids = fn(string $class) => $movements->where('reference_type', $class)->pluck('reference_id')->unique()->values();

        $details = DB::table('order_details as od')
            ->leftJoin('orders as o', 'o.id', '=', 'od.order_id')
            ->leftJoin('tables as t', 't.id', '=', 'o.table_id')
            ->whereIn('od.id', $ids(OrderDetail::class))
            ->select('od.id', 'od.order_id', 'od.product_name', 'od.quantity', 'o.status_id', 't.name as table_name')
            ->get()
            ->keyBy('id');

        $orders = DB::table('orders')->whereIn('id', $ids(Order::class))->get(['id', 'status_id'])->keyBy('id');

        $purchases = DB::table('purchases as p')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->whereIn('p.id', $ids(Purchase::class))
            ->select('p.id', 'p.invoice_number', 'p.purchase_date', 's.name as supplier')
            ->get()
            ->keyBy('id');

        $returns = DB::table('purchase_returns as r')
            ->leftJoin('suppliers as s', 's.id', '=', 'r.supplier_id')
            ->whereIn('r.id', $ids(PurchaseReturn::class))
            ->select('r.id', 'r.reason', 's.name as supplier')
            ->get()
            ->keyBy('id');

        $transformations = DB::table('inventory_transformations as t')
            ->leftJoin('inventory_items as i', 'i.id', '=', 't.source_inventory_item_id')
            ->whereIn('t.id', $ids(InventoryTransformation::class))
            ->select('t.id', 't.type', 't.event_date', 'i.name as source')
            ->get()
            ->keyBy('id');

        $batches = DB::table('production_batches')->whereIn('id', $ids(ProductionBatch::class))->get(['id', 'batch_date'])->keyBy('id');
        $weeks = DB::table('inventory_weeks')->whereIn('id', $ids(InventoryWeek::class))->get(['id', 'start_date'])->keyBy('id');

        $nets = DB::table('inventory_movements')
            ->whereIn('inventory_item_id', $movements->pluck('inventory_item_id')->unique()->values())
            ->whereIn('type', self::SALE_TYPES)
            ->where(function ($q) use ($ids) {
                $q->where(fn($q) => $q->where('reference_type', OrderDetail::class)->whereIn('reference_id', $ids(OrderDetail::class)))
                    ->orWhere(fn($q) => $q->where('reference_type', Order::class)->whereIn('reference_id', $ids(Order::class)));
            })
            ->groupBy('inventory_item_id', 'reference_type', 'reference_id')
            ->select('inventory_item_id', 'reference_type', 'reference_id')
            ->selectRaw('SUM(quantity) as net')
            ->get()
            ->keyBy(fn($row) => "{$row->inventory_item_id}|{$row->reference_type}|{$row->reference_id}");

        return $movements->each(function (InventoryMovement $movement) use ($details, $orders, $purchases, $returns, $transformations, $batches, $weeks, $nets) {
            $movement->document = 'Manual';
            $movement->description = $movement->reason_note;
            $movement->warning = null;

            $id = $movement->reference_id;
            $net = (float) ($nets->get("{$movement->inventory_item_id}|{$movement->reference_type}|{$id}")->net ?? 0);
            $stillDiscounted = abs($net) >= self::EPSILON;

            switch ($movement->reference_type) {
                case OrderDetail::class:
                    $detail = $details->get($id);

                    if (!$detail) {
                        $movement->document = "Línea #{$id}";

                        if ($stillDiscounted) {
                            $movement->warning = 'Línea eliminada sin revertir el descuento';
                        } else {
                            $movement->description = 'Línea eliminada del pedido (revertida)';
                        }
                        break;
                    }

                    $movement->document = "Pedido #{$detail->order_id}";
                    $movement->description = trim(($detail->table_name ? "{$detail->table_name} · " : '') . "{$detail->product_name} (línea x" . (int) $detail->quantity . ')');

                    if ($stillDiscounted && (int) $detail->status_id === Order::STATUS_CANCELLED) {
                        $movement->warning = 'Pedido cancelado sin revertir el descuento';
                    }
                    break;

                case Order::class:
                    $movement->document = "Pedido #{$id}";
                    $movement->description = 'Empaque del domicilio';

                    if ($stillDiscounted && (int) ($orders->get($id)->status_id ?? 0) === Order::STATUS_CANCELLED) {
                        $movement->warning = 'Pedido cancelado sin revertir el descuento';
                    }
                    break;

                case Purchase::class:
                    $purchase = $purchases->get($id);
                    $movement->document = 'Compra ' . ($purchase->invoice_number ?? "#{$id}");
                    $movement->description = $purchase
                        ? trim("{$purchase->supplier} · fecha factura " . Carbon::parse($purchase->purchase_date)->format('d/m/Y'))
                        : null;
                    break;

                case PurchaseReturn::class:
                    $return = $returns->get($id);
                    $movement->document = "Devolución #{$id}";
                    $movement->description = $return ? trim($return->supplier . ($return->reason ? " · {$return->reason}" : '')) : null;
                    break;

                case InventoryTransformation::class:
                    $transformation = $transformations->get($id);
                    $label = ($transformation->type ?? null) === InventoryTransformation::TYPE_DESPOSTE ? 'Desposte' : 'Merma';
                    $movement->document = "{$label} #{$id}";
                    $movement->description = $transformation
                        ? "Origen: {$transformation->source} · " . Carbon::parse($transformation->event_date)->format('d/m/Y')
                        : null;
                    break;

                case ProductionBatch::class:
                    $batch = $batches->get($id);
                    $movement->document = "Tanda #{$id}";
                    $movement->description = $batch ? 'Fecha ' . Carbon::parse($batch->batch_date)->format('d/m/Y') : null;
                    break;

                case InventoryWeek::class:
                    $week = $weeks->get($id);
                    $movement->document = "Cierre #{$id}";
                    $movement->description = $movement->reason_note ?: ($week ? 'Semana ' . Carbon::parse($week->start_date)->format('d/m/Y') : null);
                    break;
            }
        });
    }

    /**
     * Las reglas vigentes con las que este ítem se descuenta, siguiendo el
     * mismo orden de SalesInventorySync: el vínculo directo del producto gana
     * sobre su ficha técnica, y una unidad sin configurar impide el descuento.
     */
    public function discountRules(InventoryItem $item): Collection
    {
        $item->loadMissing('baseUnit', 'itemUnits');
        $baseUnit = $item->baseUnit->abbreviation ?? '';
        $rules = collect();

        foreach (Product::where('inventory_item_id', $item->id)->orderBy('name')->get() as $product) {
            $rules->push((object) [
                'source' => 'Reventa',
                'name' => $product->name,
                'rule' => "1 {$baseUnit} por cada unidad vendida",
                'per_unit' => 1.0,
                'warning' => null,
            ]);
        }

        $recipes = RecipeIngredient::with('product', 'unit')->where('inventory_item_id', $item->id)->get();

        foreach ($recipes as $line) {
            $name = $line->product->name ?? "Producto #{$line->product_id}";
            $unit = $line->unit->abbreviation ?? '';

            if ($line->product?->inventory_item_id) {
                $warning = 'No se aplica: el producto está vinculado directo a otro ítem de inventario.';
                $perUnit = null;
            } else {
                try {
                    $perUnit = $line->quantity * $item->factorToBase($line->unit_id);
                    $warning = null;
                } catch (\InvalidArgumentException) {
                    $perUnit = null;
                    $warning = "La unidad \"{$unit}\" no está configurada en este ítem: al vender este plato no se descuenta este ingrediente.";
                }
            }

            $rules->push((object) [
                'source' => 'Ficha técnica',
                'name' => $name,
                'rule' => (float) $line->quantity . " {$unit} por cada unidad vendida"
                    . ($perUnit !== null && $unit !== $baseUnit ? ' (= ' . round($perUnit, 4) . " {$baseUnit})" : ''),
                'per_unit' => $perUnit,
                'warning' => $warning,
            ]);
        }

        if ($item->is_default_packaging && $item->type === InventoryItem::TYPE_PACKAGING) {
            $rules->push((object) [
                'source' => 'Empaque',
                'name' => 'Pedidos para llevar y domicilios',
                'rule' => "1 {$baseUnit} por cada unidad de domicilio o marcada como empaque en mesa",
                'per_unit' => null,
                'warning' => null,
            ]);
        }

        $batchLines = BatchRecipeIngredient::with('outputItem', 'unit')->where('ingredient_inventory_item_id', $item->id)->get();

        foreach ($batchLines as $line) {
            $rules->push((object) [
                'source' => 'Ficha de tanda',
                'name' => $line->outputItem->name ?? '-',
                'rule' => (float) $line->quantity . ' ' . ($line->unit->abbreviation ?? '') . ' por cada unidad producida',
                'per_unit' => null,
                'warning' => null,
            ]);
        }

        return $rules;
    }

    /**
     * Netos de venta por línea de pedido en este ítem (las líneas totalmente
     * revertidas quedan fuera).
     */
    private function saleLines(int $itemId, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        return DB::table('inventory_movements as m')
            ->leftJoin('order_details as od', function ($join) {
                $join->on('od.id', '=', 'm.reference_id')
                    ->where('m.reference_type', '=', OrderDetail::class);
            })
            ->leftJoin('orders as o', 'o.id', '=', 'od.order_id')
            ->where('m.inventory_item_id', $itemId)
            ->whereIn('m.type', self::SALE_TYPES)
            ->when($from, fn($q) => $q->where('m.created_at', '>=', $from))
            ->when($to, fn($q) => $q->where('m.created_at', '<=', $to))
            ->groupBy('m.reference_type', 'm.reference_id', 'od.id', 'od.product_id', 'od.product_name', 'od.quantity', 'o.status_id')
            ->havingRaw('ABS(SUM(m.quantity)) >= ?', [self::EPSILON])
            ->select('m.reference_type', 'm.reference_id', 'od.id as detail_id', 'od.product_id', 'od.product_name', 'od.quantity as units', 'o.status_id')
            ->selectRaw('SUM(m.quantity) as net')
            ->get();
    }

    /**
     * Cuánto descontó cada producto vendido, para comparar contra la regla
     * configurada: unidades de las líneas y descuento real por unidad.
     */
    public function consumptionByProduct(int $itemId, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        return $this->saleLines($itemId, $from, $to)
            ->groupBy(function ($line) {
                if ($line->reference_type === Order::class) {
                    return 'order';
                }

                return $line->detail_id ? "product-{$line->product_id}" : 'deleted';
            })
            ->map(function (Collection $lines, string $key) {
                $discounted = -(float) $lines->sum('net');
                $units = str_starts_with($key, 'product-') ? (float) $lines->sum('units') : null;

                return (object) [
                    'name' => match ($key) {
                        'order' => 'Empaque de domicilios',
                        'deleted' => 'Líneas de pedido eliminadas',
                        default => $lines->first()->product_name,
                    },
                    'lines' => $lines->count(),
                    'units' => $units,
                    'discounted' => $discounted,
                    'per_unit' => $units ? $discounted / $units : null,
                ];
            })
            ->sortByDesc('discounted')
            ->values();
    }

    /**
     * Explica el saldo con hechos del kardex: entradas contra salidas, desde
     * cuándo está en negativo, ventas previas a la primera entrada y descuentos
     * vigentes cuyo pedido ya no los justifica.
     */
    public function diagnosis(InventoryItem $item): object
    {
        $movements = fn() => InventoryMovement::where('inventory_item_id', $item->id);

        $entries = (float) $movements()->where('quantity', '>', 0)->sum('quantity');
        $exits = (float) $movements()->where('quantity', '<', 0)->sum('quantity');

        $firstEntry = $movements()
            ->whereIn('type', self::ENTRY_TYPES)
            ->where('quantity', '>', 0)
            ->orderBy('id')
            ->first();

        $salesBeforeFirstEntry = (float) $movements()
            ->whereIn('type', self::SALE_TYPES)
            ->when($firstEntry, fn($q) => $q->where('id', '<', $firstEntry->id))
            ->sum('quantity');

        $negativeSince = null;

        if ((float) $item->stock < 0) {
            $lastNonNegativeId = $movements()->where('balance_after', '>=', 0)->max('id');

            $negativeSince = $movements()
                ->when($lastNonNegativeId, fn($q) => $q->where('id', '>', $lastNonNegativeId))
                ->orderBy('id')
                ->first();

            if ($negativeSince) {
                $this->describe([$negativeSince]);
            }
        }

        $lines = $this->saleLines($item->id);
        $orphanLines = $lines->filter(fn($l) => $l->reference_type === OrderDetail::class && !$l->detail_id);
        $cancelledLines = $lines->filter(fn($l) => (int) $l->status_id === Order::STATUS_CANCELLED);

        return (object) [
            'entries' => $entries,
            'exits' => $exits,
            'first_entry' => $firstEntry,
            'sales_before_first_entry' => $salesBeforeFirstEntry,
            'negative_since' => $negativeSince,
            'zero_cost_sales' => $movements()
                ->where('type', InventoryMovement::TYPE_SALE_OUT)
                ->where(fn($q) => $q->whereNull('unit_cost')->orWhere('unit_cost', 0))
                ->count(),
            'orphan_lines' => $orphanLines->count(),
            'orphan_quantity' => (float) $orphanLines->sum('net'),
            'cancelled_lines' => $cancelledLines->count(),
            'cancelled_quantity' => (float) $cancelledLines->sum('net'),
        ];
    }
}
