<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryWeek;
use App\Models\InventoryWeekCount;
use App\Models\InventoryMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InventoryWeekCounts extends Component
{
    public InventoryWeek $week;

    /** [inventory_item_id => cantidad contada (string mientras se escribe)] */
    public $counted = [];

    public $items = [];

    public function mount(InventoryWeek $week)
    {
        if (!Auth::user()?->can('inventory_weeks.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->week = $week;

        $this->items = InventoryItem::active()
            ->with('baseUnit')
            ->orderBy('type')
            ->orderBy('name')
            ->get();

        $existing = InventoryWeekCount::where('inventory_week_id', $week->id)
            ->get()
            ->keyBy('inventory_item_id');

        foreach ($this->items as $item) {
            $this->counted[$item->id] = optional($existing->get($item->id))->counted_quantity;
        }
    }

    public function render()
    {
        return view('inventory.inventory-weeks.count', [
            'isClosed' => $this->week->isClosed(),
        ]);
    }

    public function differenceFor($itemId)
    {
        $item = collect($this->items)->firstWhere('id', (int) $itemId);
        $countedValue = $this->counted[$itemId] ?? null;

        if (!$item || $countedValue === null || $countedValue === '') {
            return null;
        }

        $diffQty = (float) $countedValue - (float) $item->stock;

        return [
            'quantity' => $diffQty,
            'value' => $diffQty * $item->average_cost,
        ];
    }

    /**
     * Guarda lo capturado hasta ahora, sin cerrar la semana — se puede hacer
     * varias veces mientras la semana siga abierta.
     */
    public function saveCounts()
    {
        if ($this->week->isClosed()) {
            $this->dispatch('error', 'Esta semana ya está cerrada.');
            return;
        }

        foreach ($this->items as $item) {
            $value = $this->counted[$item->id] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $existing = InventoryWeekCount::where('inventory_week_id', $this->week->id)
                ->where('inventory_item_id', $item->id)
                ->first();

            if ($existing) {
                // No se vuelve a congelar system_quantity/unit_cost: deben quedar
                // fijos al momento en que se contó físicamente por primera vez,
                // sin importar qué movimientos ocurran después hasta el cierre.
                $existing->update([
                    'counted_quantity' => (float) $value,
                    'counted_at' => now(),
                    'counted_by' => Auth::id(),
                ]);

                continue;
            }

            InventoryWeekCount::create([
                'inventory_week_id' => $this->week->id,
                'inventory_item_id' => $item->id,
                'system_quantity' => $item->stock,
                'unit_cost' => $item->average_cost,
                'counted_quantity' => (float) $value,
                'counted_at' => now(),
                'counted_by' => Auth::id(),
            ]);
        }

        $this->dispatch('counts-saved');
    }

    /**
     * Cierra la semana: por cada producto con conteo capturado y diferencia
     * distinta de cero, ajusta el stock del sistema para que quede igual al
     * conteo físico (aplicando el delta sobre el stock actual, no sobre el
     * que había al momento de contar, por si hubo movimientos después).
     */
    public function closeWeek()
    {
        if ($this->week->isClosed()) {
            $this->dispatch('error', 'Esta semana ya está cerrada.');
            return;
        }

        $this->saveCounts();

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
