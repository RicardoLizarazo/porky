<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryTransformation;
use App\Services\Inventory\InventoryTransformationService;
use App\Livewire\Inventory\Concerns\HasUnitOptions;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class Mermas extends Component
{
    use HasUnitOptions;

    #[Validate('required|exists:inventory_items,id')]
    public $source_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $source_quantity;

    #[Validate('required|exists:units,id')]
    public $source_unit_id;

    #[Validate('required|exists:inventory_items,id')]
    public $output_inventory_item_id;

    /** % de lo procesado que queda aprovechable — más fácil de calcular a ojo que un peso exacto */
    #[Validate('required|numeric|min:0.01|max:100')]
    public $output_percent;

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

        $this->items = InventoryItem::active()->with(['baseUnit', 'itemUnits.unit'])->orderBy('name')->get();
        $this->reasons = InventoryTransformation::$reasons;
        $this->event_date = now()->format('Y-m-d');

        $this->prefillFromPurchase();
    }

    /**
     * Atajo desde "Ver compra": un enlace con ?source_inventory_item_id=&
     * source_quantity= abre el modal de Merma ya listo para ese producto,
     * sin tener que buscarlo de nuevo ni volver a digitar la cantidad. La
     * cantidad que llega por la URL ya viene en la unidad base del
     * producto (así la calculó la compra), por eso la unidad se fija ahí.
     */
    private function prefillFromPurchase(): void
    {
        $itemId = request()->query('source_inventory_item_id');
        $quantity = request()->query('source_quantity');

        $item = $itemId ? $this->items->firstWhere('id', (int) $itemId) : null;

        if (!$item) {
            return;
        }

        $this->source_inventory_item_id = (int) $itemId;
        $this->source_quantity = $quantity !== null ? (float) $quantity : null;
        $this->source_unit_id = $item->base_unit_id;
        $this->output_inventory_item_id = (int) $itemId;

        $this->dispatch('open-create-modal');
    }

    public function render()
    {
        $sourceItem = $this->sourceItem();
        $sourceQuantityBase = $this->sourceQuantityBase();
        $outputQuantity = $this->computedOutputQuantity();

        $wasteQuantity = max(0, $sourceQuantityBase - $outputQuantity);

        $recoveredCost = ($sourceItem && $outputQuantity > 0)
            ? ($sourceQuantityBase * $sourceItem->average_cost) / $outputQuantity
            : 0;

        return view('inventory.mermas.index', [
            'sourceItem' => $sourceItem,
            'outputQuantity' => $outputQuantity,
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

    private function sourceQuantityBase(): float
    {
        return $this->toBaseQuantity($this->source_inventory_item_id, $this->items, $this->source_unit_id, $this->source_quantity);
    }

    public function computedOutputQuantity(): float
    {
        if (!$this->output_percent) {
            return 0;
        }

        return $this->sourceQuantityBase() * (float) $this->output_percent / 100;
    }

    public function resetInput()
    {
        $this->reset([
            'source_inventory_item_id', 'source_quantity', 'source_unit_id', 'output_inventory_item_id',
            'output_percent', 'notes',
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
        $this->source_unit_id = null;

        // por defecto, la salida es "el mismo producto" — el caso más común (callo, yuca sin renombrar, etc.)
        if (!$this->output_inventory_item_id) {
            $this->output_inventory_item_id = $value;
        }
    }

    /**
     * Evita registrar dos veces, sin querer, la merma del mismo producto el
     * mismo día (fácil que pase si llegan varias facturas en el día). No
     * cuenta las mermas ya anuladas.
     */
    public function hasDuplicateToday(): bool
    {
        return InventoryTransformation::where('type', InventoryTransformation::TYPE_MERMA)
            ->where('source_inventory_item_id', $this->source_inventory_item_id)
            ->where('event_date', $this->event_date)
            ->where('status', '!=', InventoryTransformation::STATUS_VOIDED)
            ->exists();
    }

    public function store($forceDuplicate = false)
    {
        $this->validate();

        if (!$forceDuplicate && $this->hasDuplicateToday()) {
            $this->dispatch('confirmDuplicateMerma');
            return;
        }

        $outputQuantity = $this->computedOutputQuantity();

        $service = new InventoryTransformationService();

        $service->create([
            'type' => InventoryTransformation::TYPE_MERMA,
            'source_inventory_item_id' => $this->source_inventory_item_id,
            'source_quantity' => $this->sourceQuantityBase(),
            'purchase_id' => null,
            'reason' => $this->reason,
            'event_date' => $this->event_date,
            'notes' => $this->notes,
            'created_by' => Auth::id(),
            'outputs' => [
                [
                    'output_inventory_item_id' => $this->output_inventory_item_id,
                    'quantity' => $outputQuantity,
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
