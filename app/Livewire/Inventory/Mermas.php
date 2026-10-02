<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryTransformation;
use App\Services\Inventory\InventoryTransformationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class Mermas extends Component
{
    #[Validate('required|exists:inventory_items,id')]
    public $source_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $source_quantity;

    #[Validate('required|exists:inventory_items,id')]
    public $output_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $output_quantity;

    #[Validate('required|in:limpieza,danado,vencido,otro')]
    public $reason = 'limpieza';

    #[Validate('required|date')]
    public $event_date;

    #[Validate('nullable')]
    public $notes;

    public $items = [];
    public $reasons = [];

    public $viewingId;

    public function mount()
    {
        if (!Auth::user()?->can('mermas.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->items = InventoryItem::active()->with('baseUnit')->orderBy('name')->get();
        $this->reasons = InventoryTransformation::$reasons;
        $this->event_date = now()->format('Y-m-d');
    }

    public function render()
    {
        $sourceItem = $this->sourceItem();

        $wasteQuantity = max(0, (float) $this->source_quantity - (float) $this->output_quantity);

        $recoveredCost = ($sourceItem && $this->output_quantity > 0)
            ? ((float) $this->source_quantity * $sourceItem->average_cost) / (float) $this->output_quantity
            : 0;

        return view('inventory.mermas.index', [
            'sourceItem' => $sourceItem,
            'wasteQuantity' => $wasteQuantity,
            'recoveredCost' => $recoveredCost,
            'viewing' => $this->viewingId
                ? InventoryTransformation::with(['sourceItem.baseUnit', 'details.outputItem.baseUnit', 'createdBy', 'voidedBy'])->find($this->viewingId)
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

    public function resetInput()
    {
        $this->reset([
            'source_inventory_item_id', 'source_quantity', 'output_inventory_item_id',
            'output_quantity', 'notes',
        ]);

        $this->reason = 'limpieza';
        $this->event_date = now()->format('Y-m-d');
        $this->resetValidation();
    }

    #[On('create')]
    public function create()
    {
        $this->resetInput();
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
        // por defecto, la salida es "el mismo producto" — el caso más común (callo, yuca sin renombrar, etc.)
        if (!$this->output_inventory_item_id) {
            $this->output_inventory_item_id = $value;
        }
    }

    public function store()
    {
        $this->validate();

        if ((float) $this->output_quantity > (float) $this->source_quantity) {
            $this->addError('output_quantity', 'La cantidad aprovechable no puede ser mayor a la procesada.');
            return;
        }

        $service = new InventoryTransformationService();

        $service->create([
            'type' => InventoryTransformation::TYPE_MERMA,
            'source_inventory_item_id' => $this->source_inventory_item_id,
            'source_quantity' => $this->source_quantity,
            'purchase_id' => null,
            'reason' => $this->reason,
            'event_date' => $this->event_date,
            'notes' => $this->notes,
            'created_by' => Auth::id(),
            'outputs' => [
                [
                    'output_inventory_item_id' => $this->output_inventory_item_id,
                    'quantity' => $this->output_quantity,
                    'assigned_value' => 1,
                ],
            ],
        ]);

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    public function anular($id)
    {
        if (!Auth::user()?->can('mermas.delete')) {
            abort(403, 'No tienes permiso para anular mermas.');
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
