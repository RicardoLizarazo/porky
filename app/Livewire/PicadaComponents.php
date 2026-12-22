<?php

namespace App\Livewire;

use App\Models\InventoryItem;
use App\Models\PicadaComponent;
use App\Models\Product;
use App\Models\RecipeIngredient;
use App\Services\Picadas\PicadaComposer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Valor unitario de los componentes con los que se arman las picadas.
 */
class PicadaComponents extends Component
{
    #[Locked]
    public ?int $component_id = null;

    public bool $showForm = false;

    public $inventory_item_id = '';
    public $name = '';
    public $unit_id = '';
    public $reference_quantity = '';
    public $reference_value = '';
    public $step = 1;
    public $portion_quantity = '';
    public $is_active = true;

    public function mount()
    {
        abort_unless(Auth::user()?->can('products.view'), 403, 'No tienes permiso para acceder a esta sección.');
    }

    public function create(): void
    {
        $this->authorizeEdit();
        $this->resetForm();
        $this->showForm = true;
    }

    /**
     * Desde la revisión de picadas: configura el valor de un insumo que una
     * ficha usa y no tiene. Si ya existe (inactivo o con otra unidad), lo edita.
     */
    public function configureItem($inventoryItemId): void
    {
        $existing = PicadaComponent::where('inventory_item_id', $inventoryItemId)->first();

        if ($existing) {
            $this->edit($existing->id);
            return;
        }

        $this->create();
        $this->inventory_item_id = (int) $inventoryItemId;
        $this->updatedInventoryItemId($inventoryItemId);
    }

    public function edit($id): void
    {
        $this->authorizeEdit();
        $this->resetForm();

        $component = PicadaComponent::findOrFail($id);

        $this->component_id = $component->id;
        $this->inventory_item_id = $component->inventory_item_id;
        $this->name = $component->name;
        $this->unit_id = $component->unit_id;
        $this->reference_quantity = $component->reference_quantity;
        $this->reference_value = $component->reference_value;
        $this->step = $component->step;
        $this->portion_quantity = $component->portion_quantity ?? '';
        $this->is_active = $component->is_active;

        $this->showForm = true;
    }

    public function updatedInventoryItemId($value): void
    {
        $item = InventoryItem::find($value);

        $this->unit_id = $item?->base_unit_id ?? '';

        if ($item && blank($this->name)) {
            $this->name = $this->cleanName($item->name);
        }
    }

    public function save(): void
    {
        $this->authorizeEdit();

        $data = $this->validate([
            'inventory_item_id' => [
                'required',
                'exists:inventory_items,id',
                Rule::unique('picada_components', 'inventory_item_id')->ignore($this->component_id),
            ],
            'name' => 'required|string|max:100',
            'unit_id' => 'required|exists:units,id',
            'reference_quantity' => 'required|numeric|min:0.0001',
            'reference_value' => 'required|numeric|min:1',
            'step' => 'required|numeric|min:0.01',
            'portion_quantity' => 'nullable|numeric|min:0.0001',
            'is_active' => 'boolean',
        ], [
            'inventory_item_id.unique' => 'Este producto de inventario ya está configurado como componente.',
        ], [
            'inventory_item_id' => 'producto de inventario',
            'name' => 'nombre',
            'unit_id' => 'unidad',
            'reference_quantity' => 'cantidad',
            'reference_value' => 'valor',
            'step' => 'paso',
            'portion_quantity' => 'porción',
        ]);

        $data['portion_quantity'] = filled($data['portion_quantity']) ? $data['portion_quantity'] : null;

        // Sin conversión a la unidad base no se podría descontar del inventario
        try {
            InventoryItem::with('itemUnits')->findOrFail($data['inventory_item_id'])->factorToBase((int) $data['unit_id']);
        } catch (\InvalidArgumentException $e) {
            $this->addError('unit_id', $e->getMessage());
            return;
        }

        PicadaComponent::updateOrCreate(['id' => $this->component_id], $data);

        $this->resetForm();
        $this->dispatch('picada-component-saved', message: 'Componente guardado');
    }

    public function toggle($id): void
    {
        $this->authorizeEdit();

        $component = PicadaComponent::findOrFail($id);
        $component->update(['is_active' => !$component->is_active]);
    }

    /**
     * Crea los componentes que usan las picadas y aún no están configurados,
     * con el valor de la porción que se vende sola (producto cuya ficha lleva
     * únicamente ese ingrediente). No toca los ya configurados.
     */
    public function loadSuggested(): void
    {
        $this->authorizeEdit();

        $lines = RecipeIngredient::whereIn('product_id', Product::active()->where('is_picada', true)->pluck('id'))
            ->with('inventoryItem.itemUnits', 'unit')
            ->get()
            ->groupBy('inventory_item_id');

        $existing = PicadaComponent::pluck('inventory_item_id')->all();

        $portions = Product::active()
            ->where('is_picada', false)
            ->where('price', '>', 0)
            ->has('recipeIngredients', '=', 1)
            ->with('recipeIngredients')
            ->get()
            ->groupBy(fn ($p) => $p->recipeIngredients->first()->inventory_item_id);

        $created = 0;
        $missing = [];

        foreach ($lines as $itemId => $itemLines) {
            if (in_array($itemId, $existing)) {
                continue;
            }

            $item = $itemLines->first()->inventoryItem;

            // Unidad con la que más aparece en las fichas de las picadas
            $unitId = (int) $itemLines->countBy('unit_id')->sortDesc()->keys()->first();

            try {
                $factor = $item->factorToBase($unitId);

                $used = $itemLines->map(fn ($l) => round($l->quantity * $item->factorToBase($l->unit_id) / $factor, 4));

                $candidates = ($portions[$itemId] ?? collect())->map(fn ($p) => [
                    'price' => $p->price,
                    'quantity' => round($p->recipeIngredients->first()->quantity
                        * $item->factorToBase($p->recipeIngredients->first()->unit_id) / $factor, 4),
                ]);
            } catch (\InvalidArgumentException $e) {
                $missing[] = $item->name;
                continue;
            }

            if ($candidates->isEmpty()) {
                $missing[] = $item->name;
                continue;
            }

            // La porción igual a la de las picadas; si no hay, la más parecida
            $best = $candidates->sortBy(fn ($c) => $used->contains($c['quantity'])
                ? -1
                : abs($c['quantity'] - $used->min()))->first();

            $isGram = PicadaComposer::unitLabel($itemLines->firstWhere('unit_id', $unitId)->unit) === 'g';

            PicadaComponent::create([
                'inventory_item_id' => $itemId,
                'unit_id' => $unitId,
                'name' => $this->cleanName($item->name),
                'reference_quantity' => $best['quantity'],
                'reference_value' => $best['price'],
                'step' => $isGram ? 10 : min(1, $used->min()),
                'is_active' => true,
            ]);

            $created++;
        }

        $this->dispatch('picada-component-saved', message: "{$created} componentes agregados."
            . ($missing ? ' Sin porción de referencia (configúralos a mano): ' . implode(', ', $missing) . '.' : ' Revisa los valores antes de usarlos.'));
    }

    public function closeForm(): void
    {
        $this->resetForm();
    }

    public function render()
    {
        $composer = new PicadaComposer();

        // Compara la suma de los componentes de cada picada con su precio
        $picadas = Product::active()->where('is_picada', true)->orderBy('price')->orderBy('name')->get()
            ->map(function ($product) use ($composer) {
                $lines = collect($composer->catalog($product))->filter(fn ($l) => $l['base'] > 0);

                return [
                    'name' => $product->name,
                    'price' => $product->price,
                    'sum' => $lines->sum(fn ($l) => $l['base'] * (float) $l['unit_value']),
                    'without_value' => $lines->where('locked', true)->where('fixed', false)->map(fn ($l) => $l['name'])->all(),
                    'fixed' => $lines->where('fixed', true)->pluck('name')->implode(', '),
                    'has_recipe' => $lines->isNotEmpty(),
                ];
            });

        $selectedItem = $this->inventory_item_id
            ? InventoryItem::with('baseUnit', 'itemUnits.unit')->find($this->inventory_item_id)
            : null;

        return view('picadas.components', [
            'components' => PicadaComponent::with('inventoryItem', 'unit')->orderBy('name')->get(),
            'picadas' => $picadas,
            'inventoryItems' => $this->showForm ? InventoryItem::active()->orderBy('name')->pluck('name', 'id') : collect(),
            'unitOptions' => $selectedItem
                ? collect([$selectedItem->baseUnit])->merge($selectedItem->itemUnits->pluck('unit'))->unique('id')
                : collect(),
        ]);
    }

    private function authorizeEdit(): void
    {
        abort_unless(Auth::user()?->can('products.edit'), 403);
    }

    private function cleanName(string $name): string
    {
        return mb_convert_case(trim(str_ireplace('porky', '', $name)), MB_CASE_TITLE);
    }

    private function resetForm(): void
    {
        $this->reset();
        $this->resetValidation();
    }
}
