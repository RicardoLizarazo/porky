<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryTransformation;
use App\Models\Purchase;
use App\Services\Inventory\InventoryTransformationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class Despostes extends Component
{
    #[Validate('required|exists:inventory_items,id')]
    public $source_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $source_quantity;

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

        $this->items = InventoryItem::active()->with('baseUnit')->orderBy('name')->get();
        $this->event_date = now()->format('Y-m-d');
    }

    public function render()
    {
        $sourceItem = $this->sourceItem();

        $totalCost = $sourceItem ? (float) $this->source_quantity * (float) $sourceItem->average_cost : 0;

        $weightTotal = collect($this->outputs)->sum(
            fn ($o) => (float) ($o['quantity'] ?: 0) * (float) ($o['assigned_value'] ?: 0)
        );

        $assignedValueTotal = collect($this->outputs)->sum(
            fn ($o) => (float) ($o['quantity'] ?: 0) * (float) ($o['assigned_value'] ?: 0)
        );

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

    public function outputCost($index)
    {
        $sourceItem = $this->sourceItem();

        if (!$sourceItem || empty($this->outputs[$index]['quantity']) || empty($this->outputs[$index]['assigned_value'])) {
            return 0;
        }

        $totalCost = (float) $this->source_quantity * (float) $sourceItem->average_cost;

        $weightTotal = collect($this->outputs)->sum(
            fn ($o) => (float) ($o['quantity'] ?: 0) * (float) ($o['assigned_value'] ?: 0)
        );

        if ($weightTotal <= 0) {
            return 0;
        }

        $weight = (float) $this->outputs[$index]['quantity'] * (float) $this->outputs[$index]['assigned_value'];

        return $totalCost * ($weight / $weightTotal);
    }

    public function resetInput()
    {
        $this->reset(['source_inventory_item_id', 'source_quantity', 'purchase_id', 'notes', 'outputs', 'purchaseOptions']);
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
        $this->outputs[] = ['output_inventory_item_id' => '', 'quantity' => '', 'assigned_value' => ''];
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
            'event_date' => 'required|date',
            'outputs' => 'required|array|min:1',
            'outputs.*.output_inventory_item_id' => 'required|exists:inventory_items,id',
            'outputs.*.quantity' => 'required|numeric|min:0.0001',
            'outputs.*.assigned_value' => 'required|numeric|min:0',
        ]);

        $service = new InventoryTransformationService();

        $service->create([
            'type' => InventoryTransformation::TYPE_DESPOSTE,
            'source_inventory_item_id' => $this->source_inventory_item_id,
            'source_quantity' => $this->source_quantity,
            'purchase_id' => $this->purchase_id ?: null,
            'reason' => null,
            'event_date' => $this->event_date,
            'notes' => $this->notes,
            'created_by' => Auth::id(),
            'outputs' => $this->outputs,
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
