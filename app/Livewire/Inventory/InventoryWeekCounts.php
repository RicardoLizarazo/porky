<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Livewire\Inventory\Concerns\HasUnitOptions;
use App\Models\InventoryItem;
use App\Models\InventoryWeek;
use App\Models\InventoryWeekCount;
use App\Models\InventoryMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryWeekCounts extends Component
{
    use HasUnitOptions;

    public InventoryWeek $week;

    /** [inventory_item_id => cantidad contada en la unidad elegida (string mientras se escribe)] */
    public $counted = [];

    /** [inventory_item_id => unit_id en que se digita el conteo] */
    public $countUnit = [];

    public $search = '';

    public $items = [];

    /**
     * Lo congelado por producto al guardar su conteo por primera vez:
     * [inventory_item_id => ['system_quantity', 'unit_cost', 'counted_at']].
     * Es contra esto que se ajusta al cerrar, así que es lo que se muestra.
     */
    public $snapshots = [];

    public function mount(InventoryWeek $week)
    {
        if (!Auth::user()?->can('inventory_weeks.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->week = $week;

        // Además de los activos, se incluyen los que tienen conteo en esta
        // semana aunque se hayan desactivado después, para que una semana
        // cerrada siempre muestre todo lo que se contó.
        $countedItemIds = InventoryWeekCount::where('inventory_week_id', $week->id)
            ->pluck('inventory_item_id');

        // Orden alfabético sin distinguir mayúsculas, tildes ni espacios
        // sobrantes al inicio del nombre (hay productos como " Magui").
        $this->items = InventoryItem::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $countedItemIds))
            ->with(['baseUnit', 'itemUnits.unit'])
            ->get()
            ->sortBy(fn (InventoryItem $item) => self::normalize($item->name))
            ->values();

        $this->loadSnapshots();

        $lastUnits = $this->lastUsedUnits();

        foreach ($this->items as $item) {
            $snapshot = $this->snapshots[$item->id] ?? null;

            if ($snapshot && $snapshot['counted_unit_id'] && $snapshot['counted_unit_quantity'] !== null) {
                // Se muestra tal como se digitó (p. ej. 25 Kg).
                $this->countUnit[$item->id] = $snapshot['counted_unit_id'];
                $this->counted[$item->id] = $snapshot['counted_unit_quantity'];
            } elseif ($snapshot) {
                // Conteos anteriores a la unidad de conteo: quedaron en unidad base.
                $this->countUnit[$item->id] = $item->base_unit_id;
                $this->counted[$item->id] = $snapshot['counted_quantity'];
            } else {
                // Sin conteo aún: se propone la unidad usada la última vez,
                // si sigue configurada para el producto.
                $lastUnit = $lastUnits[$item->id] ?? null;
                $this->countUnit[$item->id] = $lastUnit && $this->factorFor($item, $lastUnit) !== null
                    ? $lastUnit
                    : $item->base_unit_id;
                $this->counted[$item->id] = null;
            }
        }
    }

    /**
     * Livewire vuelve a consultar los productos en cada petición sin sus
     * relaciones; se cargan en bloque para no hacer una consulta por producto
     * cada vez que se digita una cantidad.
     */
    public function hydrate()
    {
        if ($this->items instanceof \Illuminate\Database\Eloquent\Collection) {
            $this->items->loadMissing(['baseUnit', 'itemUnits.unit']);
        }
    }

    public function render()
    {
        $term = self::normalize($this->search);

        $visibleItems = $term === ''
            ? $this->items
            : collect($this->items)->filter(
                fn ($item) => Str::contains(self::normalize($item->name . ' ' . $item->code), $term)
            );

        return view('inventory.inventory-weeks.count', [
            'isClosed' => $this->week->isClosed(),
            'visibleItems' => $visibleItems,
        ]);
    }

    /**
     * Al cambiar la unidad de un producto ya digitado, se convierte la cifra
     * para que siga representando la misma cantidad (25.000 Gr → 25 Kg).
     */
    public function updatingCountUnit($newUnitId, $itemId)
    {
        $item = collect($this->items)->firstWhere('id', (int) $itemId);
        $baseQuantity = $this->countedBaseFor($itemId);
        $newFactor = $item ? $this->factorFor($item, $newUnitId) : null;

        if ($baseQuantity === null || !$newFactor) {
            return;
        }

        $this->counted[$itemId] = round($baseQuantity / $newFactor, 4);
    }

    private static function normalize(?string $text): string
    {
        return Str::lower(Str::ascii(trim((string) $text)));
    }

    private function factorFor(InventoryItem $item, $unitId): ?float
    {
        try {
            return $item->factorToBase((int) $unitId);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }

    /** [inventory_item_id => unit_id] del conteo más reciente que guardó unidad. */
    private function lastUsedUnits(): array
    {
        return InventoryWeekCount::query()
            ->whereNotNull('counted_unit_id')
            ->where('inventory_week_id', '!=', $this->week->id)
            ->orderBy('counted_at')
            ->pluck('counted_unit_id', 'inventory_item_id')
            ->all();
    }

    /**
     * Cantidad contada convertida a la unidad base del producto, o null si
     * no se ha digitado o la unidad no es válida para el producto.
     */
    public function countedBaseFor($itemId): ?float
    {
        $value = $this->counted[$itemId] ?? null;

        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }

        $item = collect($this->items)->firstWhere('id', (int) $itemId);
        $factor = $item ? $this->factorFor($item, $this->countUnit[$itemId] ?? $item->base_unit_id) : null;

        return $factor === null ? null : (float) $value * $factor;
    }

    private function loadSnapshots(): void
    {
        $this->snapshots = InventoryWeekCount::where('inventory_week_id', $this->week->id)
            ->get()
            ->mapWithKeys(fn (InventoryWeekCount $count) => [
                $count->inventory_item_id => [
                    'system_quantity' => (float) $count->system_quantity,
                    'counted_quantity' => $count->counted_quantity,
                    'counted_unit_id' => $count->counted_unit_id,
                    'counted_unit_quantity' => $count->counted_unit_quantity,
                    'unit_cost' => (float) $count->unit_cost,
                    'counted_at' => $count->counted_at?->format('d/m/Y H:i'),
                ],
            ])
            ->all();
    }

    /**
     * Stock del sistema contra el que se compara el conteo: el congelado si el
     * producto ya tiene conteo guardado; si no, el actual (solo mientras la
     * semana siga abierta — en una cerrada, sin conteo no hay referencia).
     */
    public function systemQuantityFor($itemId): ?float
    {
        if (isset($this->snapshots[$itemId])) {
            return $this->snapshots[$itemId]['system_quantity'];
        }

        if ($this->week->isClosed()) {
            return null;
        }

        $item = collect($this->items)->firstWhere('id', (int) $itemId);

        return $item ? (float) $item->stock : null;
    }

    public function differenceFor($itemId)
    {
        $item = collect($this->items)->firstWhere('id', (int) $itemId);
        $countedBase = $this->countedBaseFor($itemId);
        $systemQuantity = $this->systemQuantityFor($itemId);

        if (!$item || $systemQuantity === null || $countedBase === null) {
            return null;
        }

        $unitCost = $this->snapshots[$itemId]['unit_cost'] ?? (float) $item->average_cost;
        $diffQty = $countedBase - $systemQuantity;

        return [
            'quantity' => $diffQty,
            'value' => $diffQty * $unitCost,
        ];
    }

    /**
     * Veces que el conteo puede alejarse del stock del sistema antes de pedir
     * confirmación. Atrapa errores de unidad (51.200 digitado en Kg en vez de
     * Gr = 51.200.000 g) sin molestar con diferencias normales de la semana.
     */
    private const SUSPICIOUS_RATIO = 10;

    /**
     * Mensaje de alerta si la cantidad contada es 10 veces mayor o menor que
     * el stock del sistema; null si se ve razonable. Un conteo en 0 o un stock
     * en 0/negativo no se alerta: no hay proporción con qué comparar.
     */
    public function suspiciousCountFor($itemId): ?string
    {
        $countedBase = $this->countedBaseFor($itemId);
        $systemQuantity = $this->systemQuantityFor($itemId);

        if ($countedBase === null || $systemQuantity === null || $countedBase <= 0 || $systemQuantity <= 0) {
            return null;
        }

        $ratio = $countedBase / $systemQuantity;

        if ($ratio < self::SUSPICIOUS_RATIO && $ratio > 1 / self::SUSPICIOUS_RATIO) {
            return null;
        }

        $item = collect($this->items)->firstWhere("id", (int) $itemId);
        $base = $item->baseUnit->abbreviation ?? "";
        $unitId = (int) ($this->countUnit[$itemId] ?? $item->base_unit_id);
        $typed = self::number((float) $this->counted[$itemId]) . " " . ($this->unitAbbreviation($item, $unitId) ?? $base);
        $converted = $unitId !== (int) $item->base_unit_id ? " = " . self::number($countedBase) . " " . $base : "";

        return ($ratio >= self::SUSPICIOUS_RATIO ? "Mucho mayor" : "Mucho menor")
            . " que el sistema: digitó {$typed}{$converted} y el sistema tiene "
            . self::number($systemQuantity) . " {$base}. Revise la unidad de conteo.";
    }

    /** [nombre => mensaje] de los productos digitados con conteo sospechoso. */
    private function suspiciousCounts(): array
    {
        $list = [];

        foreach ($this->items as $item) {
            if ($message = $this->suspiciousCountFor($item->id)) {
                $list[] = ["name" => trim($item->name), "message" => $message];
            }
        }

        return $list;
    }

    private function unitAbbreviation(InventoryItem $item, int $unitId): ?string
    {
        if ($unitId === (int) $item->base_unit_id) {
            return $item->baseUnit->abbreviation ?? null;
        }

        return $item->itemUnits->firstWhere("unit_id", $unitId)?->unit?->abbreviation;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, ",", "."), "0"), ",");
    }

    /**
     * Guarda lo capturado hasta ahora, sin cerrar la semana — se puede hacer
     * varias veces mientras la semana siga abierta.
     */
    public function saveCounts(bool $confirmed = false)
    {
        if ($this->week->isClosed()) {
            $this->dispatch('error', 'Esta semana ya está cerrada.');
            return;
        }

        if (!$confirmed && $suspicious = $this->suspiciousCounts()) {
            $this->dispatch('confirm-suspicious-counts', items: $suspicious, action: 'saveCounts');
            return;
        }

        foreach ($this->items as $item) {
            $baseQuantity = $this->countedBaseFor($item->id);

            if ($baseQuantity === null) {
                continue;
            }

            $unitFields = [
                'counted_unit_id' => (int) ($this->countUnit[$item->id] ?? $item->base_unit_id),
                'counted_unit_quantity' => (float) $this->counted[$item->id],
            ];

            $existing = InventoryWeekCount::where('inventory_week_id', $this->week->id)
                ->where('inventory_item_id', $item->id)
                ->first();

            if ($existing) {
                // No se vuelve a congelar system_quantity/unit_cost: deben quedar
                // fijos al momento en que se contó físicamente por primera vez,
                // sin importar qué movimientos ocurran después hasta el cierre.
                // Fecha y usuario solo cambian si cambió la cantidad: volver a
                // guardar (o cerrar la semana) no debe borrar cuándo se contó.
                // Cambiar solo la unidad (25.000 Gr → 25 Kg) no es recontar.
                if (abs((float) $existing->counted_quantity - $baseQuantity) > 0.0000001) {
                    $existing->update($unitFields + [
                        'counted_quantity' => $baseQuantity,
                        'counted_at' => now(),
                        'counted_by' => Auth::id(),
                    ]);
                } else {
                    $existing->update($unitFields);
                }

                continue;
            }

            InventoryWeekCount::create($unitFields + [
                'inventory_week_id' => $this->week->id,
                'inventory_item_id' => $item->id,
                'system_quantity' => $item->stock,
                'unit_cost' => $item->average_cost,
                'counted_quantity' => $baseQuantity,
                'counted_at' => now(),
                'counted_by' => Auth::id(),
            ]);
        }

        $this->loadSnapshots();

        $this->dispatch('counts-saved');
    }

    /**
     * Cierra la semana: por cada producto con conteo capturado y diferencia
     * distinta de cero, ajusta el stock del sistema para que quede igual al
     * conteo físico (aplicando el delta sobre el stock actual, no sobre el
     * que había al momento de contar, por si hubo movimientos después).
     */
    public function closeWeek(bool $confirmed = false)
    {
        if ($this->week->isClosed()) {
            $this->dispatch('error', 'Esta semana ya está cerrada.');
            return;
        }

        // Un conteo sospechoso ajustaría el stock con ese valor: se confirma antes.
        if (!$confirmed && $suspicious = $this->suspiciousCounts()) {
            $this->dispatch('confirm-suspicious-counts', items: $suspicious, action: 'closeWeek');
            return;
        }

        $this->saveCounts(true);

        DB::transaction(function () {
            $counts = InventoryWeekCount::where('inventory_week_id', $this->week->id)
                ->whereNotNull('counted_quantity')
                ->get();

            foreach ($counts as $count) {
                $delta = (float) $count->counted_quantity - (float) $count->system_quantity;

                if (abs($delta) < 0.0000001) {
                    continue;
                }

                $item = InventoryItem::whereKey($count->inventory_item_id)->lockForUpdate()->first();

                if (!$item) {
                    continue;
                }

                $newStock = $item->stock + $delta;
                $newAverage = $delta > 0
                    ? $item->applyWeightedAverage($delta, $count->unit_cost)
                    : $item->average_cost;

                $item->update(['stock' => $newStock, 'average_cost' => $newAverage]);

                InventoryMovement::create([
                    'inventory_item_id' => $item->id,
                    'type' => InventoryMovement::TYPE_COUNT_ADJUSTMENT,
                    'quantity' => $delta,
                    'unit_cost' => $count->unit_cost,
                    'balance_after' => $newStock,
                    'reason_note' => 'Ajuste por conteo físico — cierre semana ' . $this->week->start_date->format('d/m/Y'),
                    'reference_id' => $this->week->id,
                    'reference_type' => InventoryWeek::class,
                    'created_by' => Auth::id(),
                ]);
            }

            $this->week->update([
                'status' => InventoryWeek::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => Auth::id(),
            ]);
        });

        $this->week->refresh();

        $this->dispatch('week-closed');
    }
}
