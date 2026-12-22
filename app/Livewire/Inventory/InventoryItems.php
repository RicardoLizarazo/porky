<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryItemUnit;
use App\Models\BatchRecipeIngredient;
use App\Models\RecipeIngredient;
use App\Models\Unit;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Validate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class InventoryItems extends Component
{
    #[Locked]
    public $inventory_item_id;

    #[Validate('required|min:2|max:255')]
    public $name;

    #[Validate('nullable|max:100')]
    public $code;

    #[Validate('required|in:raw_material,resale,packaging,cleaning,prepared')]
    public $type = 'raw_material';

    #[Validate('required|exists:units,id')]
    public $base_unit_id;

    #[Validate('nullable|numeric|min:0')]
    public $min_stock;

    #[Validate('boolean')]
    public $is_active = 1;

    #[Validate('boolean')]
    public $is_default_packaging = false;

    #[Validate('nullable')]
    public $notes;

    /** unidades alternas de compra/manejo: [['unit_id'=>, 'factor_to_base'=>], ...] */
    public $altUnits = [];

    public $units = [];
    public $types = [];

    // Ficha de producción (para items tipo 'prepared', ej. Longaniza, Rellena)
    public $batchProductId;
    public $batchProductName;
    public $batchRows = [];   // [['ingredient_inventory_item_id'=>, 'unit_id'=>, 'quantity'=>]]
    public $batchInventoryItems = [];

    public function mount()
    {
        if (!Auth::user()?->can('inventory_items.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->units = Unit::orderBy('name')->get();
        $this->types = InventoryItem::$types;
    }

    public function render()
    {
        return view('inventory.inventory-items.index', [
            'totalValue' => InventoryItem::query()
                ->selectRaw('SUM(stock * average_cost) as total')
                ->value('total') ?? 0,
            'batchCostPreview' => collect($this->batchRows)->sum(function ($row) {
                if (empty($row['ingredient_inventory_item_id']) || empty($row['unit_id']) || ($row['quantity'] ?? '') === '') {
                    return 0;
                }

                $item = collect($this->batchInventoryItems)->firstWhere('id', (int) $row['ingredient_inventory_item_id']);

                if (!$item) {
                    return 0;
                }

                try {
                    $factor = $item->factorToBase((int) $row['unit_id']);
                } catch (\InvalidArgumentException $e) {
                    return 0;
                }

                return $item->average_cost * $factor * (float) $row['quantity'];
            }),
        ]);
    }

    public function resetInput()
    {
        $this->reset([
            'name', 'code', 'type', 'base_unit_id', 'min_stock',
            'is_active', 'is_default_packaging', 'notes', 'altUnits',
        ]);

        $this->type = 'raw_material';
        $this->is_active = 1;
        $this->is_default_packaging = false;
        $this->resetValidation();
    }

    #[On('create')]
    public function create()
    {
        $this->resetInput();
        $this->dispatch('open-create-modal');
    }

    public function addAltUnit()
    {
        $this->altUnits[] = ['unit_id' => '', 'factor_to_base' => ''];
    }

    public function removeAltUnit($index)
    {
        unset($this->altUnits[$index]);
        $this->altUnits = array_values($this->altUnits);
    }

    private function syncAltUnits(InventoryItem $item)
    {
        $item->itemUnits()->delete();

        foreach ($this->altUnits as $row) {
            if (empty($row['unit_id']) || $row['factor_to_base'] === '' || $row['unit_id'] == $item->base_unit_id) {
                continue;
            }

            InventoryItemUnit::create([
                'inventory_item_id' => $item->id,
                'unit_id' => $row['unit_id'],
                'factor_to_base' => $row['factor_to_base'],
            ]);
        }
    }

    /**
     * Impide dejar sin configurar una unidad que una ficha técnica o de tanda
     * sigue usando (al quitar una unidad alterna o cambiar la unidad base).
     */
    private function unitsInUseError(InventoryItem $item): ?string
    {
        $validUnitIds = collect($this->altUnits)
            ->reject(fn($row) => empty($row['unit_id']) || $row['factor_to_base'] === '')
            ->pluck('unit_id')
            ->push($this->base_unit_id);

        $recipes = RecipeIngredient::with('product')
            ->where('inventory_item_id', $item->id)
            ->whereNotIn('unit_id', $validUnitIds)
            ->get()
            ->map(fn($line) => $line->product->name ?? null);

        $batches = BatchRecipeIngredient::with('outputItem')
            ->where('ingredient_inventory_item_id', $item->id)
            ->whereNotIn('unit_id', $validUnitIds)
            ->get()
            ->map(fn($line) => $line->outputItem->name ?? null);

        $names = $recipes->concat($batches)->filter()->unique();

        if ($names->isEmpty()) {
            return null;
        }

        return 'No se puede guardar: estas fichas usan una unidad que quedaría sin configurar: ' . $names->implode(', ') . '.';
    }

    public function store()
    {
        $this->validate();

        $item = InventoryItem::create([
            'name' => $this->name,
            'code' => $this->code,
            'type' => $this->type,
            'base_unit_id' => $this->base_unit_id,
            'min_stock' => $this->min_stock ?: null,
            'is_active' => (bool) $this->is_active,
            'is_default_packaging' => $this->type === InventoryItem::TYPE_PACKAGING && (bool) $this->is_default_packaging,
            'notes' => $this->notes,
        ]);

        $this->syncAltUnits($item);

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    #[On('edit')]
    public function edit($id)
    {
        $this->resetInput();

        $item = InventoryItem::with('itemUnits')->findOrFail($id);

        $this->inventory_item_id = $id;
        $this->name = $item->name;
        $this->code = $item->code;
        $this->type = $item->type;
        $this->base_unit_id = $item->base_unit_id;
        $this->min_stock = $item->min_stock;
        // 1/0 y no booleano: el select compara contra las opciones "1"/"0"
        $this->is_active = $item->is_active ? 1 : 0;
        $this->is_default_packaging = (bool) $item->is_default_packaging;
        $this->notes = $item->notes;

        $this->altUnits = $item->itemUnits->map(fn($u) => [
            'unit_id' => $u->unit_id,
            'factor_to_base' => $u->factor_to_base,
        ])->toArray();

        $this->dispatch('open-edit-modal');
    }

    public function update()
    {
        $this->validate();

        $item = InventoryItem::findOrFail($this->inventory_item_id);

        if ($error = $this->unitsInUseError($item)) {
            $this->dispatch('error', $error);
            return;
        }

        $item->update([
            'name' => $this->name,
            'code' => $this->code,
            'type' => $this->type,
            'base_unit_id' => $this->base_unit_id,
            'min_stock' => $this->min_stock ?: null,
            'is_active' => (bool) $this->is_active,
            'is_default_packaging' => $this->type === InventoryItem::TYPE_PACKAGING && (bool) $this->is_default_packaging,
            'notes' => $this->notes,
        ]);

        $this->syncAltUnits($item);

        $this->dispatch('update');
        $this->dispatch('refreshDatatable');
    }

    public function delete($id)
    {
        try {
            $item = InventoryItem::findOrFail($id);

            if ($item->stock > 0) {
                $this->dispatch('error', 'No se puede eliminar: el producto tiene existencias en inventario.');
                return;
            }

            $item->delete();
            $this->dispatch('refreshDatatable');
        } catch (\Exception $e) {
            $this->dispatch('error', 'No se puede eliminar: el producto tiene movimientos o compras asociadas.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FICHA DE PRODUCCIÓN (RECETA DE TANDA)
    |--------------------------------------------------------------------------
    */

    #[On('inventory-item-batch-recipe')]
    public function manageBatchRecipe($id)
    {
        $item = InventoryItem::with('batchRecipeIngredients')->findOrFail($id);

        $this->batchProductId = $item->id;
        $this->batchProductName = $item->name;

        $this->batchInventoryItems = InventoryItem::active()
            ->where('id', '!=', $item->id)
            ->with('baseUnit', 'itemUnits.unit')
            ->orderBy('name')
            ->get();

        $this->batchRows = $item->batchRecipeIngredients->map(fn ($line) => [
            'ingredient_inventory_item_id' => $line->ingredient_inventory_item_id,
            'unit_id' => $line->unit_id,
            'quantity' => $line->quantity,
        ])->toArray();

        $this->dispatch('open-batch-recipe-modal');
    }

    public function unitOptionsForBatchIngredient($inventoryItemId)
    {
        $item = collect($this->batchInventoryItems)->firstWhere('id', (int) $inventoryItemId);

        if (!$item) {
            return [];
        }

        $options = [
            ['id' => $item->base_unit_id, 'label' => $item->baseUnit->name . ' (' . $item->baseUnit->abbreviation . ')'],
        ];

        foreach ($item->itemUnits as $itemUnit) {
            $options[] = [
                'id' => $itemUnit->unit_id,
                'label' => $itemUnit->unit->name . ' (' . $itemUnit->unit->abbreviation . ')',
            ];
        }

        return $options;
    }

    public function addBatchRow()
    {
        $this->batchRows[] = ['ingredient_inventory_item_id' => '', 'unit_id' => '', 'quantity' => ''];
    }

    public function removeBatchRow($index)
    {
        unset($this->batchRows[$index]);
        $this->batchRows = array_values($this->batchRows);
    }

    public function saveBatchRecipe()
    {
        $this->validate([
            'batchRows.*.ingredient_inventory_item_id' => 'required|exists:inventory_items,id',
            'batchRows.*.unit_id' => 'required|exists:units,id',
            'batchRows.*.quantity' => 'required|numeric|min:0.0001',
        ]);

        $item = InventoryItem::findOrFail($this->batchProductId);

        $item->batchRecipeIngredients()->delete();

        $rows = collect($this->batchRows)
            ->keyBy('ingredient_inventory_item_id')
            ->values();

        foreach ($rows as $row) {
            BatchRecipeIngredient::create([
                'output_inventory_item_id' => $item->id,
                'ingredient_inventory_item_id' => $row['ingredient_inventory_item_id'],
                'unit_id' => $row['unit_id'],
                'quantity' => $row['quantity'],
            ]);
        }

        $this->dispatch('success');
        $this->dispatch('batch-recipe-saved');
    }
}
