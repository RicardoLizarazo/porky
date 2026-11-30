<?php

namespace App\Livewire\Inventory;

use App\Exports\InventoryKardexExport;
use App\Exports\InventoryTraceabilityExport;
use App\Models\InventoryItem;
use App\Models\InventorySyncIssue;
use App\Services\Inventory\InventoryTraceabilityService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class InventoryTraceability extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $date_from;
    public $date_to;
    public $search = '';

    /** all | negative | moved | mismatch */
    public $status = 'all';

    #[Url(as: 'item')]
    public $selectedItemId;

    public function mount()
    {
        if (!Auth::user()?->can('inventory_movements.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }
    }

    public function updatedDateFrom()
    {
        $this->resetPage();
    }

    public function updatedDateTo()
    {
        $this->resetPage();
    }

    public function selectItem($itemId)
    {
        $this->selectedItemId = $itemId;
        $this->resetPage();
        $this->dispatch('open-trace-modal');
    }

    public function closeItem()
    {
        $this->selectedItemId = null;
        $this->resetPage();
    }

    private function from(): ?Carbon
    {
        return $this->date_from ? Carbon::parse($this->date_from)->startOfDay() : null;
    }

    private function to(): ?Carbon
    {
        return $this->date_to ? Carbon::parse($this->date_to)->endOfDay() : null;
    }

    private function rows(InventoryTraceabilityService $service)
    {
        $search = mb_strtolower(trim($this->search));

        return $service->summary($this->from(), $this->to())
            ->when($search !== '', fn($rows) => $rows->filter(fn($row) => str_contains(mb_strtolower($row->name), $search)))
            ->when($this->status === 'negative', fn($rows) => $rows->where('stock', '<', 0))
            ->when($this->status === 'moved', fn($rows) => $rows->where('has_movements', true))
            ->when($this->status === 'mismatch', fn($rows) => $rows->where('difference', '!=', 0))
            ->values();
    }

    public function render(InventoryTraceabilityService $service)
    {
        $selectedItem = $this->selectedItemId
            ? InventoryItem::with('baseUnit', 'itemUnits.unit')->find($this->selectedItemId)
            : null;

        $data = [
            'rows' => $this->rows($service),
            'negativeCount' => InventoryItem::where('stock', '<', 0)->count(),
            'pendingIssues' => InventorySyncIssue::pending()->count(),
            'selectedItem' => $selectedItem,
        ];

        if ($selectedItem) {
            $movements = $service->kardexQuery($selectedItem->id, $this->from(), $this->to())->paginate(30);
            $service->describe($movements->getCollection());

            $data += [
                'bigUnit' => $this->bigUnit($selectedItem),
                'movements' => $movements,
                'diagnosis' => $service->diagnosis($selectedItem),
                'rules' => $service->discountRules($selectedItem),
                'consumption' => $service->consumptionByProduct($selectedItem->id, $this->from(), $this->to()),
            ];
        }

        return view('inventory.traceability.index', $data);
    }

    /**
     * Unidad mayor para mostrar junto a la base (ej. Gr → Kl, ml → lt),
     * así el usuario no confunde 108.870 Gr con 108,87 Kl.
     */
    private function bigUnit(InventoryItem $item): ?object
    {
        $base = mb_strtolower($item->baseUnit->abbreviation ?? '');
        $targets = match ($base) {
            'gr', 'g', 'grs' => ['kl', 'kg'],
            'ml', 'cc' => ['lt', 'l'],
            default => null,
        };

        if (!$targets) {
            return null;
        }

        $configured = $item->itemUnits->first(
            fn($itemUnit) => in_array(mb_strtolower($itemUnit->unit->abbreviation ?? ''), $targets, true)
                && $itemUnit->factor_to_base > 1
        );

        return (object) [
            'abbreviation' => $configured->unit->abbreviation ?? ($targets[0] === 'kl' ? 'Kl' : 'lt'),
            'name' => $configured->unit->name ?? ($targets[0] === 'kl' ? 'Kilogramo' : 'Litro'),
            'factor' => $configured->factor_to_base ?? 1000,
        ];
    }

    public function exportSummary(InventoryTraceabilityService $service)
    {
        return Excel::download(
            new InventoryTraceabilityExport($this->rows($service)),
            'trazabilidad-inventario-' . now()->format('Y-m-d') . '.xlsx'
        );
    }

    public function exportKardex(InventoryTraceabilityService $service)
    {
        $item = InventoryItem::with('baseUnit')->findOrFail($this->selectedItemId);

        $movements = $service->describe($service->kardexQuery($item->id, $this->from(), $this->to())->get());

        return Excel::download(
            new InventoryKardexExport($movements, $item->baseUnit->abbreviation ?? ''),
            'kardex-' . str($item->name)->slug() . '-' . now()->format('Y-m-d') . '.xlsx'
        );
    }
}
