<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\ProductionBatch;
use App\Livewire\Inventory\Concerns\HasUnitOptions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class ProductionBatches extends Component
{
    use HasUnitOptions;

    #[Validate('required|exists:inventory_items,id')]
    public $output_inventory_item_id;

    #[Validate('required|numeric|min:0.0001')]
    public $quantity_produced;

    #[Validate('required|exists:units,id')]
    public $quantity_produced_unit_id;

    #[Validate('required|date')]
    public $batch_date;

    #[Validate('nullable')]
    public $notes;

    public $outputItems = [];

    public $viewingId;

    public function mount()
    {
        if (!Auth::user()?->can('production_batches.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->outputItems = InventoryItem::active()
            ->where('type', InventoryItem::TYPE_PREPARED)
            ->whereHas('batchRecipeIngredients')
            ->with(['baseUnit', 'itemUnits.unit'])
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
            'viewing' => $this->viewingId
                ? ProductionBatch::with(['outputItem.baseUnit', 'ingredients.ingredientItem.baseUnit', 'createdBy', 'voidedBy'])->find($this->viewingId)
                : null,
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
    private function quantityProducedBase(): float
    {
        return $this->toBaseQuantity($this->output_inventory_item_id, $this->outputItems, $this->quantity_produced_unit_id, $this->quantity_produced);
    }

    private function consumptionPreview(): array
    {
        $item = $this->outputItem();

        if (!$item || !$this->quantity_produced || !$this->quantity_produced_unit_id) {
            return [];
        }

        $quantityProducedBase = $this->quantityProducedBase();

        $recipe = $item->batchRecipeIngredients()->with('ingredientItem')->get();

        return $recipe->map(function ($line) use ($quantityProducedBase) {
            $factor = $line->ingredientItem->factorToBase($line->unit_id);
            $quantityConsumed = $factor * (float) $line->quantity * $quantityProducedBase;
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
        $this->reset(['output_inventory_item_id', 'quantity_produced', 'quantity_produced_unit_id', 'notes']);
        $this->batch_date = now()->format('Y-m-d');
        $this->resetValidation();
    }

    public function updatedOutputInventoryItemId()
    {
        $this->quantity_produced_unit_id = null;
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

    public function store()
    {
        $this->validate();

        $preview = $this->consumptionPreview();

        if (empty($preview)) {
            $this->addError('output_inventory_item_id', 'Este producto no tiene ficha de producción cargada.');
            return;
        }

        $quantityProducedBase = $this->quantityProducedBase();

        $totalCost = collect($preview)->sum('subtotal');
        $unitCost = $totalCost / $quantityProducedBase;

        DB::transaction(function () use ($preview, $totalCost, $unitCost, $quantityProducedBase) {
            $batch = ProductionBatch::create([
                'output_inventory_item_id' => $this->output_inventory_item_id,
                'quantity_produced' => $quantityProducedBase,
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
            $newAverage = $outputItem->applyWeightedAverage($quantityProducedBase, $unitCost);
            $newOutputStock = $outputItem->stock + $quantityProducedBase;

            $outputItem->update(['stock' => $newOutputStock, 'average_cost' => $newAverage]);

            InventoryMovement::create([
                'inventory_item_id' => $outputItem->id,
                'type' => InventoryMovement::TYPE_PRODUCTION_IN,
                'quantity' => $quantityProducedBase,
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

    /**
     * Anula una tanda ya registrada: restituye el stock de cada insumo
     * consumido (eso nunca tocó el costo promedio, así que basta con
     * devolverlo) y, si nada más tocó el producto de salida desde entonces,
     * también deshace exactamente el efecto que tuvo sobre SU costo
     * promedio ponderado — igual que la anulación de compras, porque
     * producir una tanda mezcla el costo nuevo con el que ya había.
     * El registro original nunca se edita ni se borra.
     */
    public function anular($id)
    {
        if (!Auth::user()?->can('production_batches.delete')) {
            abort(403, 'No tienes permiso para anular tandas de producción.');
        }

        $batch = ProductionBatch::with('ingredients')->findOrFail($id);

        if ($batch->status === ProductionBatch::STATUS_VOIDED) {
            $this->dispatch('error', 'Esta tanda ya fue anulada.');
            return;
        }

        try {
            DB::transaction(function () use ($batch) {
                $outputItem = InventoryItem::whereKey($batch->output_inventory_item_id)->lockForUpdate()->first();

                if ($outputItem->stock < $batch->quantity_produced) {
                    throw new \RuntimeException(
                        "No se puede anular: \"{$outputItem->name}\" ya tiene menos stock disponible ({$outputItem->stock}) que lo que produjo esta tanda ({$batch->quantity_produced}) — probablemente ya se vendió, se usó en una receta o se transformó."
                    );
                }

                $lastMovement = InventoryMovement::where('inventory_item_id', $outputItem->id)
                    ->orderByDesc('id')
                    ->first();

                $isLastMovementThisBatch = $lastMovement
                    && $lastMovement->reference_type === ProductionBatch::class
                    && $lastMovement->reference_id === $batch->id
                    && $lastMovement->type === InventoryMovement::TYPE_PRODUCTION_IN;

                if (!$isLastMovementThisBatch) {
                    throw new \RuntimeException(
                        "No se puede anular: \"{$outputItem->name}\" ya tuvo otro movimiento de inventario después de esta tanda (otra tanda, venta, ajuste, etc.) — el costo promedio ya cambió y no se puede recalcular con precisión. Corrígelo manualmente con un ajuste de inventario."
                    );
                }

                $newOutputStock = $outputItem->stock - $batch->quantity_produced;
                $newAverage = $newOutputStock > 0
                    ? (($outputItem->stock * $outputItem->average_cost) - ($batch->quantity_produced * $batch->unit_cost)) / $newOutputStock
                    : 0;

                $outputItem->update(['stock' => $newOutputStock, 'average_cost' => $newAverage]);

                InventoryMovement::create([
                    'inventory_item_id' => $outputItem->id,
                    'type' => InventoryMovement::TYPE_PRODUCTION_REVERSAL_OUT,
                    'quantity' => -$batch->quantity_produced,
                    'unit_cost' => $batch->unit_cost,
                    'balance_after' => $newOutputStock,
                    'reference_id' => $batch->id,
                    'reference_type' => ProductionBatch::class,
                    'created_by' => Auth::id(),
                ]);

                foreach ($batch->ingredients as $ingredientLine) {
                    $ingredient = InventoryItem::whereKey($ingredientLine->ingredient_inventory_item_id)->lockForUpdate()->first();

                    $newStock = $ingredient->stock + $ingredientLine->quantity_consumed;
                    $ingredient->update(['stock' => $newStock]);

                    InventoryMovement::create([
                        'inventory_item_id' => $ingredient->id,
                        'type' => InventoryMovement::TYPE_PRODUCTION_REVERSAL_IN,
                        'quantity' => $ingredientLine->quantity_consumed,
                        'unit_cost' => $ingredientLine->unit_cost,
                        'balance_after' => $newStock,
                        'reference_id' => $batch->id,
                        'reference_type' => ProductionBatch::class,
                        'created_by' => Auth::id(),
                    ]);
                }

                $batch->update([
                    'status' => ProductionBatch::STATUS_VOIDED,
                    'voided_at' => now(),
                    'voided_by' => Auth::id(),
                ]);
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('error', $e->getMessage());
            return;
        }

        $this->dispatch('voided');
        $this->dispatch('refreshDatatable');
    }
}
