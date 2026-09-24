<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryTransformation;
use App\Models\InventoryMovement;
use App\Exports\WasteReportExport;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;

class WasteReport extends Component
{
    public $inventory_item_id;
    public $date_from;
    public $date_to;

    public $items = [];

    public function mount()
    {
        if (!Auth::user()?->can('waste_report.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->items = InventoryItem::orderBy('name')->get();
        $this->date_from = now()->startOfMonth()->format('Y-m-d');
        $this->date_to = now()->endOfMonth()->format('Y-m-d');
    }

    public function render()
    {
        $rows = $this->rows();

        return view('inventory.waste-report.index', [
            'rows' => $rows,
            'totalValue' => $rows->sum('value'),
        ]);
    }

    public function rows()
    {
        [$from, $to] = [
            Carbon::parse($this->date_from)->startOfDay(),
            Carbon::parse($this->date_to)->endOfDay(),
        ];

        $fromTransformations = InventoryTransformation::with('sourceItem', 'details')
            ->where('type', InventoryTransformation::TYPE_MERMA)
            ->whereBetween('event_date', [$from, $to])
            ->when($this->inventory_item_id, fn($q) => $q->where('source_inventory_item_id', $this->inventory_item_id))
            ->get()
            ->map(function (InventoryTransformation $t) {
                $outputQty = $t->details->sum('quantity');
                $wasteQty = max(0, (float) $t->source_quantity - $outputQty);

                return (object) [
                    'date' => $t->event_date,
                    'product' => $t->sourceItem->name ?? '-',
                    'source' => 'Merma/Alistamiento',
                    'quantity' => $wasteQty,
                    'value' => $wasteQty * (float) $t->source_unit_cost,
                    'percent' => $t->source_quantity > 0 ? ($wasteQty / $t->source_quantity) * 100 : null,
                ];
            });

        $fromManual = InventoryMovement::with('inventoryItem')
            ->where('type', InventoryMovement::TYPE_WASTE_OUT)
            ->whereBetween('created_at', [$from, $to])
            ->when($this->inventory_item_id, fn($q) => $q->where('inventory_item_id', $this->inventory_item_id))
            ->get()
            ->map(fn(InventoryMovement $m) => (object) [
                'date' => $m->created_at,
                'product' => $m->inventoryItem->name ?? '-',
                'source' => 'Salida manual (Ajustes)',
                'quantity' => abs($m->quantity),
                'value' => abs($m->quantity) * (float) $m->unit_cost,
                'percent' => null,
            ]);

        return $fromTransformations->concat($fromManual)->sortByDesc('date')->values();
    }

    public function exportExcel()
    {
        return Excel::download(
            new WasteReportExport($this->rows()),
            'informe-merma-' . now()->format('Y-m-d') . '.xlsx'
        );
    }
}
