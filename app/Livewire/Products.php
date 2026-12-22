<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\Product;
use App\Models\Category;
use App\Models\KitchenStation;
use App\Models\ProductRule;
use App\Models\ProductOption;
use App\Models\InventoryItem;
use App\Models\RecipeIngredient;
use Livewire\Attributes\Validate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;

class Products extends Component
{
    use WithFileUploads;

    #[Locked]
    public $product_id;

    #[Validate('required|min:3')]
    public $name;

    #[Validate('nullable')]
    public $code;

    #[Validate('required|exists:categories,id')]
    public $category_id;

    #[Validate('required|numeric|min:0')]
    public $price;

    #[Validate('nullable')]
    public $description;

    #[Validate('nullable|numeric|min:0')]
    public $packaging_cost = 0;

    #[Validate('boolean')]
    public $is_visible = true;

    #[Validate('boolean')]
    public $is_active = true;

    #[Validate('boolean')]
    public $allow_manual_price = false;

    // Se puede armar a la medida al tomar el pedido (requiere ficha técnica)
    #[Validate('boolean')]
    public $is_picada = false;

    // Producto de inventario (tipo "reventa") que se descuenta solo al
    // vender este producto, ej. cerveza/gaseosa. Opcional.
    #[Validate('nullable|exists:inventory_items,id')]
    public $inventory_item_id;

    // Ahora es un arreglo: un producto puede pertenecer a varias
    // estaciones (ej. una picada que va a Parrilla y a Picadas).
    #[Validate('array')]
    public $kitchen_station_ids = [];

    #[Validate('nullable|image|max:2048')] // 2MB
    public $image;

    public $image_preview;

    public $availableRules = [];
    public $selectedRules = [];
    public $productId;
    public $productName;
    
    public $optionProductId;
    public $optionProductName;
    public $productOptions = [];   // [['id'=>1,'name'=>'Con Dulce']

    // Ficha técnica (receta)
    public $recipeProductId;
    public $recipeProductName;
    public $recipeProductHasInventoryLink = false;
    public $recipeRows = [];   // [['inventory_item_id'=>, 'unit_id'=>, 'quantity'=>]]
    public $recipeInventoryItems = [];

    public function render()
    {
        return view('restaurante.products.index',[
            'categories' => Category::pluck('name','id'),
            'kitchenStations' => KitchenStation::active()
                ->pluck('name','id'),
            'inventoryItems' => InventoryItem::active()
                ->where('type', InventoryItem::TYPE_RESALE)
                ->pluck('name', 'id'),
            'recipeCostPreview' => collect($this->recipeRows)->sum(function ($row) {
                if (empty($row['inventory_item_id']) || empty($row['unit_id']) || $row['quantity'] === '') {
                    return 0;
                }

                $item = collect($this->recipeInventoryItems)->firstWhere('id', (int) $row['inventory_item_id']);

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
            'name',
            'code',
            'category_id',
            'kitchen_station_ids',
            'price',
            'description',
            'packaging_cost',
            'is_visible',
            'is_active',
            'allow_manual_price',
            'is_picada',
            'inventory_item_id',
            'image',
            'image_preview'
        ]);

        $this->kitchen_station_ids = [];
        $this->packaging_cost = 0;
        $this->is_visible = true;
        $this->is_active = true;
        $this->allow_manual_price = false;
        $this->is_picada = false;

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

        $imagePath = null;

        if ($this->image) {
            $imagePath = $this->image->store('products', 'public');
        }

        $product = Product::create([
            'name' => $this->name,
            'code' => $this->code,
            'category_id' => $this->category_id,
            'inventory_item_id' => $this->inventory_item_id ?: null,
            'price' => $this->price,
            'description' => $this->description,
            'packaging_cost' => $this->packaging_cost ?? 0,
            'allow_manual_price' => $this->allow_manual_price,
            'is_picada' => $this->is_picada,
            'is_visible' => $this->is_visible,
            'is_active' => $this->is_active,
            'image' => $imagePath,
        ]);

        // Guarda las estaciones marcadas en la tabla pivote
        $product->kitchenStations()->sync($this->kitchen_station_ids);

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    #[On('edit')]
    public function edit($id)
    {
        $product = Product::with('kitchenStations')
            ->findOrFail($id);

        $this->product_id = $id;
        $this->name = $product->name;
        $this->code = $product->code;
        $this->category_id = $product->category_id;
        $this->kitchen_station_ids = $product->kitchenStations
            ->pluck('id')
            ->toArray();
        $this->price = $product->price;
        $this->description = $product->description;
        $this->packaging_cost = $product->packaging_cost;
        $this->allow_manual_price = $product->allow_manual_price;
        $this->is_picada = $product->is_picada;
        $this->is_visible = $product->is_visible;
        $this->is_active = $product->is_active;
        $this->inventory_item_id = $product->inventory_item_id;

        $this->image_preview = $product->image_url;

        $this->dispatch('open-edit-modal');
    }

    public function update()
    {
        $this->validate();

        $product = Product::findOrFail($this->product_id);

        $imagePath = $product->image;

        if ($this->image) {
            $imagePath = $this->image->store('products', 'public');
        }

        $product->update([
            'name' => $this->name,
            'code' => $this->code,
            'category_id' => $this->category_id,
            'inventory_item_id' => $this->inventory_item_id ?: null,
            'price' => $this->price,
            'description' => $this->description,
            'packaging_cost' => $this->packaging_cost ?? 0,
            'allow_manual_price' => $this->allow_manual_price,
            'is_picada' => $this->is_picada,
            'is_visible' => $this->is_visible,
            'is_active' => $this->is_active,
            'image' => $imagePath,
        ]);

        // Reemplaza el set de estaciones por el que quedó marcado
        // (sync borra las que se desmarcaron y agrega las nuevas)
        $product->kitchenStations()->sync($this->kitchen_station_ids);

        $this->dispatch('update');
        $this->dispatch('refreshDatatable');
    }

    #[On('product-rules')]
    public function manageRules($id)
    {
        $product = Product::with('rules')
            ->findOrFail($id);

        $this->productId = $product->id;
        $this->productName = $product->name;

        $this->selectedRules = $product->rules
            ->pluck('id')
            ->toArray();

        $this->availableRules = ProductRule::where('is_active', true)
            ->orderBy('name')
            ->get();

        $this->dispatch('open-rules-modal');
    }

    public function saveRules()
    {
        Product::find($this->productId)
            ->rules()
            ->sync($this->selectedRules);

        $this->dispatch('success');

        $this->dispatch('rules-saved');
    }

    public function delete($id)
    {
        Product::findOrFail($id)->delete();
        $this->dispatch('refreshDatatable');
    }
    

    #[On('product-options')]
    public function manageOptions($id)
    {
        $product = Product::findOrFail($id);
    
        $this->optionProductId   = $product->id;
        $this->optionProductName = $product->name;
    
        $this->productOptions = ProductOption::where('product_id', $product->id)
            ->orderBy('sort_order')
            ->get(['id', 'name'])
            ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name])
            ->toArray();
    
        $this->dispatch('open-options-modal');
    }
    
    public function addOptionRow()
    {
        $this->productOptions[] = ['id' => null, 'name' => ''];
    }
    
    public function removeOptionRow($index)
    {
        unset($this->productOptions[$index]);
    
        $this->productOptions = array_values($this->productOptions);
    }
    
    public function saveOptions()
    {
        $keepIds = [];
    
        foreach ($this->productOptions as $i => $row) {
    
            // El pipe es el separador del campo comment en PosOrder:
            // si entra en el nombre, rompe el parseo del empaque.
            $name = trim(str_replace(['|', ','], ' ', $row['name'] ?? ''));
    
            if ($name === '') {
                continue;
            }
    
            if (! empty($row['id'])) {
    
                ProductOption::where('id', $row['id'])
                    ->where('product_id', $this->optionProductId)
                    ->update(['name' => $name, 'sort_order' => $i]);
    
                $keepIds[] = $row['id'];
    
            } else {
    
                $keepIds[] = ProductOption::create([
                    'product_id' => $this->optionProductId,
                    'name'       => $name,
                    'sort_order' => $i,
                    'active'     => true,
                ])->id;
            }
        }
    
        ProductOption::where('product_id', $this->optionProductId)
            ->whereNotIn('id', $keepIds)
            ->delete();
    
        $this->dispatch('success');
        $this->dispatch('options-saved');
    }

    /*
    |--------------------------------------------------------------------------
    | FICHA TÉCNICA (RECETA)
    |--------------------------------------------------------------------------
    */

    #[On('product-recipe')]
    public function manageRecipe($id)
    {
        $product = Product::with('recipeIngredients')->findOrFail($id);

        $this->recipeProductId = $product->id;
        $this->recipeProductName = $product->name;
        $this->recipeProductHasInventoryLink = (bool) $product->inventory_item_id;

        $this->recipeInventoryItems = InventoryItem::active()
            ->with('baseUnit', 'itemUnits.unit')
            ->orderBy('name')
            ->get();

        $this->recipeRows = $product->recipeIngredients->map(fn ($line) => [
            'inventory_item_id' => $line->inventory_item_id,
            'unit_id' => $line->unit_id,
            'quantity' => $line->quantity,
        ])->toArray();

        $this->dispatch('open-recipe-modal');
    }

    public function unitOptionsForRecipeItem($inventoryItemId)
    {
        $item = collect($this->recipeInventoryItems)->firstWhere('id', (int) $inventoryItemId);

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

    public function addRecipeRow()
    {
        $this->recipeRows[] = ['inventory_item_id' => '', 'unit_id' => '', 'quantity' => ''];
    }

    public function removeRecipeRow($index)
    {
        unset($this->recipeRows[$index]);
        $this->recipeRows = array_values($this->recipeRows);
    }

    public function saveRecipe()
    {
        $this->validate([
            'recipeRows.*.inventory_item_id' => 'required|exists:inventory_items,id',
            'recipeRows.*.unit_id' => 'required|exists:units,id',
            'recipeRows.*.quantity' => 'required|numeric|min:0.0001',
        ]);

        // Una unidad que no sea la base ni una alterna del ítem impediría
        // descontar ese ingrediente al vender.
        $items = InventoryItem::with('itemUnits')
            ->whereIn('id', collect($this->recipeRows)->pluck('inventory_item_id'))
            ->get()
            ->keyBy('id');

        foreach ($this->recipeRows as $index => $row) {
            $item = $items[$row['inventory_item_id']];

            if ((int) $row['unit_id'] !== (int) $item->base_unit_id && !$item->itemUnits->contains('unit_id', (int) $row['unit_id'])) {
                $this->addError("recipeRows.{$index}.unit_id", "Esta unidad no está configurada para {$item->name}.");
            }
        }

        // Cada producto va una sola vez, con su cantidad total: el inventario y
        // el armador de picadas lo identifican por producto.
        collect($this->recipeRows)
            ->map(fn ($row) => (int) $row['inventory_item_id'])
            ->duplicates()
            ->each(fn ($itemId, $index) => $this->addError(
                "recipeRows.{$index}.inventory_item_id",
                trim($items[$itemId]->name) . ' ya está en la ficha. Déjalo una sola vez con la cantidad total (ej. 2).'
            ));

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $product = Product::findOrFail($this->recipeProductId);

        $product->recipeIngredients()->delete();

        foreach ($this->recipeRows as $row) {
            RecipeIngredient::create([
                'product_id' => $product->id,
                'inventory_item_id' => $row['inventory_item_id'],
                'unit_id' => $row['unit_id'],
                'quantity' => $row['quantity'],
            ]);
        }

        $this->dispatch('success');
        $this->dispatch('recipe-saved');
    }
}