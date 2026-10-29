<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryTransformation;
use App\Models\Purchase;
use App\Services\Inventory\InventoryTransformationService;
use App\Livewire\Inventory\Concerns\HasUnitOptions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class Despostes extends Component
{
    use HasUnitOptions;

    #[Validate('required|exists:inventory_items,id')]
    public $source_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $source_quantity;

    #[Validate('required|exists:units,id')]
    public $source_unit_id;

    public $purchase_id;

    #[Validate('required|date')]
    public $event_date;

    #[Validate('nullable')]
    public $notes;

    public $outputs = [];

    public $items = [];
    public $purchaseOptions = [];

    public $viewingId;

    public function mount()
    {
        if (!Auth::user()?->can('despostes.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->items = InventoryItem::active()->with(['baseUnit', 'itemUnits.unit'])->orderBy('name')->get();
        $this->event_date = now()->format('Y-m-d');
    }

    public function render()
    {
        $sourceItem = $this->sourceItem();
        $sourceQuantityBase = $this->sourceQuantityBase();

        $totalCost = $sourceItem ? $sourceQuantityBase * (float) $sourceItem->average_cost : 0;

        $weightTotal = collect($this->outputs)->map(
            fn ($o, $i) => $this->outputQuantityBase($i) * (float) ($o['assigned_value'] ?: 0)
        )->sum();

        $assignedValueTotal = $weightTotal;

        return view('inventory.despostes.index', [
            'sourceItem' => $sourceItem,
            'totalCost' => $totalCost,
            'weightTotal' => $weightTotal,
            'assignedValueTotal' => $assignedValueTotal,
            'belowPaidValue' => $totalCost > 0 && $weightTotal > 0 && $assignedValueTotal < $totalCost,
            'viewing' => $this->viewingId
                ? InventoryTransformation::with(['sourceItem.baseUnit', 'purchase.supplier', 'details.outputItem.baseUnit', 'createdBy', 'voidedBy'])->find($this->viewingId)
                : null,
        ]);
    }

    private function sourceItem()
    {
        if (!$this->source_inventory_item_id) {
            return null;
        }

        return collect($this->items)->firstWhere('id', (int) $this->source_inventory_item_id);
    }

    private function sourceQuantityBase(): float
    {
        return $this->toBaseQuantity($this->source_inventory_item_id, $this->items, $this->source_unit_id, $this->source_quantity);
    }

    private function outputQuantityBase($index): float
    {
        if (!isset($this->outputs[$index])) {
            return 0;
        }

        $row = $this->outputs[$index];

        return $this->toBaseQuantity($row['output_inventory_item_id'] ?? null, $this->items, $row['unit_id'] ?? null, $row['quantity'] ?? null);
    }

    public function outputCost($index)
    {
        $sourceItem = $this->sourceItem();

        if (!$sourceItem || $this->outputQuantityBase($index) <= 0 || empty($this->outputs[$index]['assigned_value'])) {
            return 0;
        }

        $totalCost = $this->sourceQuantityBase() * (float) $sourceItem->average_cost;

        $weightTotal = collect($this->outputs)->map(
            fn ($o, $i) => $this->outputQuantityBase($i) * (float) ($o['assigned_value'] ?: 0)
        )->sum();

        if ($weightTotal <= 0) {
            return 0;
        }

        $weight = $this->outputQuantityBase($index) * (float) $this->outputs[$index]['assigned_value'];

        return $totalCost * ($weight / $weightTotal);
    }

    public function resetInput()
    {
        $this->reset(['source_inventory_item_id', 'source_quantity', 'source_unit_id', 'purchase_id', 'notes', 'outputs', 'purchaseOptions']);
        $this->event_date = now()->format('Y-m-d');
        $this->resetValidation();
    }

    #[On('create')]
    public function create()
    {
        $this->resetInput();
        $this->addOutput();
        $this->dispatch('open-create-modal');
    }

    #[On('view')]
    public function view($id)
    {
        $this->viewingId = $id;
        $this->dispatch('open-view-modal');
    }

    public function updatedSourceInventoryItemId($value)
    {
        $this->purchase_id = null;
        $this->source_unit_id = null;

        // Compras confirmadas que incluyan este producto como línea, para poder
        // referenciar de qué proveedor viene el lote que se está despostando.
        $this->purchaseOptions = $value
            ? Purchase::confirmed()
                ->whereHas('details', fn ($q) => $q->where('inventory_item_id', $value))
                ->with('supplier')
                ->orderByDesc('id')
                ->get()
            : collect();
    }

    public function addOutput()
    {
        $this->outputs[] = ['output_inventory_item_id' => '', 'unit_id' => '', 'quantity' => '', 'assigned_value' => ''];
    }

    public function removeOutput($index)
    {
        unset($this->outputs[$index]);
        $this->outputs = array_values($this->outputs);
    }

    public function store()
    {
        $this->validate([
            'source_inventory_item_id' => 'required|exists:inventory_items,id',
            'source_quantity' => 'required|numeric|min:0.0001',
            'source_unit_id' => 'required|exists:units,id',
            'event_date' => 'required|date',
            'outputs' => 'required|array|min:1',
            'outputs.*.output_inventory_item_id' => 'required|exists:inventory_items,id',
            'outputs.*.unit_id' => 'required|exists:units,id',
            'outputs.*.quantity' => 'required|numeric|min:0.0001',
            'outputs.*.assigned_value' => 'required|numeric|min:0',
        ]);

        $service = new InventoryTransformationService();

        $outputsInBase = collect($this->outputs)->map(fn ($o, $i) => [
            'output_inventory_item_id' => $o['output_inventory_item_id'],
            'quantity' => $this->outputQuantityBase($i),
            'assigned_value' => $o['assigned_value'],
        ])->toArray();

        $service->create([
            'type' => InventoryTransformation::TYPE_DESPOSTE,
            'source_inventory_item_id' => $this->source_inventory_item_id,
            'source_quantity' => $this->sourceQuantityBase(),
            'purchase_id' => $this->purchase_id ?: null,
            'reason' => null,
            'event_date' => $this->event_date,
            'notes' => $this->notes,
            'created_by' => Auth::id(),
            'outputs' => $outputsInBase,
        ]);

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    public function anular($id)
    {
        if (!Auth::user()?->can('despostes.delete')) {
            abort(403, 'No tienes permiso para anular desposte.');
        }

        $transformation = InventoryTransformation::findOrFail($id);

        try {
            (new InventoryTransformationService())->reverse($transformation, Auth::id());
        } catch (\RuntimeException $e) {
            $this->dispatch('error', $e->getMessage());
            return;
        }

        $this->dispatch('voided');
        $this->dispatch('refreshDatatable');
    }
}
