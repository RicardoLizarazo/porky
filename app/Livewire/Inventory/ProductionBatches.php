<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\ProductionBatch;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class ProductionBatches extends Component
{
    #[Validate('required|exists:inventory_items,id')]
    public $output_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $quantity_produced;

    #[Validate('required|date')]
    public $batch_date;

    #[Validate('nullable')]
    public $notes;

    public $outputItems = [];

    public function mount()
    {
        if (!Auth::user()?->can('production_batches.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->outputItems = InventoryItem::active()
            ->where('type', InventoryItem::TYPE_PREPARED)
            ->whereHas('batchRecipeIngredients')
            ->with('baseUnit')
            ->orderBy('name')
            ->get();

        $this->batch_date = now()->format('Y-m-d');
    }

    public function render()
    {
        $preview = $this->consumptionPreview();

        return view('inventory.production-batches.index', [
            'outputItem' => $this->outputItem(),
            'preview' => $preview,
            'totalCost' => collect($preview)->sum('subtotal'),
        ]);
    }

    private function outputItem()
    {
        if (!$this->output_inventory_item_id) {
            return null;
        }

        return collect($this->outputItems)->firstWhere('id', (int) $this->output_inventory_item_id);
    }

    /**
     * Consumo estimado de cada insumo de la ficha, multiplicado por la
     * cantidad a producir — lo mismo que se aplicará al confirmar.
     */
    private function consumptionPreview(): array
    {
        $item = $this->outputItem();

        if (!$item || !$this->quantity_produced) {
            return [];
        }

        $recipe = $item->batchRecipeIngredients()->with('ingredientItem')->get();

        return $recipe->map(function ($line) {
            $factor = $line->ingredientItem->factorToBase($line->unit_id);
            $quantityConsumed = $factor * (float) $line->quantity * (float) $this->quantity_produced;
            $unitCost = $line->ingredientItem->average_cost;

            return [
                'ingredient_inventory_item_id' => $line->ingredient_inventory_item_id,
                'name' => $line->ingredientItem->name,
                'quantity_consumed' => $quantityConsumed,
                'unit_cost' => $unitCost,
                'subtotal' => $quantityConsumed * $unitCost,
                'stock_available' => $line->ingredientItem->stock,
            ];
        })->toArray();
    }

    public function resetInput()
    {
        $this->reset(['output_inventory_item_id', 'quantity_produced', 'notes']);
        $this->batch_date = now()->format('Y-m-d');
        $this->resetValidation();
    }

    #[On('create')]
    public function create()
    {
        $this->resetInput();
        $this->dispatch('open-create-modal');
    }

    public function store()
    {
        $this->validate();

        $preview = $this->consumptionPreview();

        if (empty($preview)) {
            $this->addError('output_inventory_item_id', 'Este producto no tiene ficha de producción cargada.');
            return;
        }

        $totalCost = collect($preview)->sum('subtotal');
        $unitCost = $totalCost / (float) $this->quantity_produced;

        DB::transaction(function () use ($preview, $totalCost, $unitCost) {
            $batch = ProductionBatch::create([
                'output_inventory_item_id' => $this->output_inventory_item_id,
                'quantity_produced' => $this->quantity_produced,
                'total_cost' => $totalCost,
                'unit_cost' => $unitCost,
                'batch_date' => $this->batch_date,
                'notes' => $this->notes,
                'created_by' => Auth::id(),
            ]);

            foreach ($preview as $line) {
                $ingredient = InventoryItem::whereKey($line['ingredient_inventory_item_id'])->lockForUpdate()->first();

                $newStock = $ingredient->stock - $line['quantity_consumed'];
                $ingredient->update(['stock' => $newStock]);

                InventoryMovement::create([
                    'inventory_item_id' => $ingredient->id,
                    'type' => InventoryMovement::TYPE_PRODUCTION_OUT,
                    'quantity' => -$line['quantity_consumed'],
                    'unit_cost' => $line['unit_cost'],
                    'balance_after' => $newStock,
                    'reference_id' => $batch->id,
                    'reference_type' => ProductionBatch::class,
                    'created_by' => Auth::id(),
                ]);

                $batch->ingredients()->create([
                    'ingredient_inventory_item_id' => $ingredient->id,
                    'quantity_consumed' => $line['quantity_consumed'],
                    'unit_cost' => $line['unit_cost'],
                    'subtotal' => $line['subtotal'],
                ]);
            }

            $outputItem = InventoryItem::whereKey($this->output_inventory_item_id)->lockForUpdate()->first();
            $newAverage = $outputItem->applyWeightedAverage((float) $this->quantity_produced, $unitCost);
            $newOutputStock = $outputItem->stock + (float) $this->quantity_produced;

            $outputItem->update(['stock' => $newOutputStock, 'average_cost' => $newAverage]);

            InventoryMovement::create([
                'inventory_item_id' => $outputItem->id,
                'type' => InventoryMovement::TYPE_PRODUCTION_IN,
                'quantity' => (float) $this->quantity_produced,
                'unit_cost' => $unitCost,
                'balance_after' => $newOutputStock,
                'reference_id' => $batch->id,
                'reference_type' => ProductionBatch::class,
                'created_by' => Auth::id(),
            ]);
        });

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }
}
