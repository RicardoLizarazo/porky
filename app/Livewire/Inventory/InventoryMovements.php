<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\Supplier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Attributes\On;

class InventoryMovements extends Component
{
    #[Validate('required|exists:inventory_items,id')]
    public $inventory_item_id;

    #[Validate('required|in:waste_out,employee_consumption_out,consumption_out,adjustment')]
    public $type = 'waste_out';

    /** sólo aplica cuando type = adjustment */
    public $direction = 'decrease';

    #[Validate('required|numeric|min:0.0001')]
    public $quantity;

    public $unit_cost;

    #[Validate('required|min:5')]
    public $reason_note;

    public $items = [];
    public $types = [];

    /*
    |--------------------------------------------------------------------------
    | SALIDA MASIVA (sólo aplica cuando type = consumption_out)
    |--------------------------------------------------------------------------
    */

    public $suppliers = [];
    public $itemTypes = [];

    public $bulkTypeFilter = '';
    public $bulkSupplierFilter = '';
    public $bulkSearch = '';

    /** ids de productos marcados en el listado */
    public array $bulkSelected = [];

    /** cantidades por producto: [inventory_item_id => cantidad] */
    public array $bulkQuantities = [];

    public function mount()
    {
        if (!Auth::user()?->can('inventory_movements.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->items = InventoryItem::active()->with('baseUnit')->orderBy('name')->get();
        $this->suppliers = Supplier::where('status', true)->orderBy('name')->get(['id', 'name']);
        $this->itemTypes = InventoryItem::$types;

        $this->types = [
            InventoryMovement::TYPE_WASTE_OUT => InventoryMovement::$types[InventoryMovement::TYPE_WASTE_OUT],
            InventoryMovement::TYPE_EMPLOYEE_CONSUMPTION_OUT => InventoryMovement::$types[InventoryMovement::TYPE_EMPLOYEE_CONSUMPTION_OUT],
            InventoryMovement::TYPE_CONSUMPTION_OUT => InventoryMovement::$types[InventoryMovement::TYPE_CONSUMPTION_OUT],
            InventoryMovement::TYPE_ADJUSTMENT => InventoryMovement::$types[InventoryMovement::TYPE_ADJUSTMENT],
        ];
    }

    public function render()
    {
        return view('inventory.movements.index');
    }

    public function resetInput()
    {
        $this->reset(['inventory_item_id', 'quantity', 'unit_cost', 'reason_note', 'direction']);
        $this->resetBulk();
        $this->type = 'waste_out';
        $this->direction = 'decrease';
        $this->resetValidation();
    }

    public function resetBulk()
    {
        $this->reset(['bulkTypeFilter', 'bulkSupplierFilter', 'bulkSearch', 'bulkSelected', 'bulkQuantities']);
    }

    #[On('create')]
    public function create()
    {
        $this->resetInput();
        $this->dispatch('open-create-modal');
    }

    public function updatedInventoryItemId($value)
    {
        $item = collect($this->items)->firstWhere('id', (int) $value);
        $this->unit_cost = $item?->average_cost;
    }

    public function isIncrease(): bool
    {
        return $this->type === 'adjustment' && $this->direction === 'increase';
    }

    public function isBulk(): bool
    {
        return $this->type === InventoryMovement::TYPE_CONSUMPTION_OUT;
    }

    public function updatedType()
    {
        $this->resetValidation();
    }

    /**
     * Productos visibles en el listado masivo según los filtros (tipo, proveedor, búsqueda).
     * La selección se conserva aunque un producto quede oculto por un filtro.
     */
    public function bulkItems()
    {
        $items = collect($this->items);

        if ($this->bulkTypeFilter !== '') {
            $items = $items->where('type', $this->bulkTypeFilter);
        }

        if ($this->bulkSupplierFilter !== '') {
            $supplierItemIds = DB::table('supplier_inventory_item')
                ->where('supplier_id', $this->bulkSupplierFilter)
                ->pluck('inventory_item_id')
                ->all();

            $items = $items->whereIn('id', $supplierItemIds);
        }

        $search = mb_strtolower(trim($this->bulkSearch));
        if ($search !== '') {
            $items = $items->filter(fn ($item) => str_contains(mb_strtolower($item->name), $search)
                || str_contains(mb_strtolower((string) $item->code), $search));
        }

        return $items->values();
    }

    /** ids seleccionados normalizados a enteros (los checkbox envían strings) */
    protected function selectedIds(): array
    {
        return array_values(array_unique(array_map('intval', $this->bulkSelected)));
    }

    /** Al digitar una cantidad > 0 el producto queda marcado automáticamente */
    public function updatedBulkQuantities($value, $key)
    {
        if (is_numeric($value) && (float) $value > 0 && !in_array((int) $key, $this->selectedIds(), true)) {
            $this->bulkSelected[] = (string) $key;
        }
    }

    public function selectAllVisible()
    {
        $visibleIds = $this->bulkItems()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->bulkSelected = array_values(array_unique(array_merge(
            array_map('strval', $this->bulkSelected),
            $visibleIds
        )));
    }

    public function deselectAllVisible()
    {
        $visibleIds = $this->bulkItems()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->bulkSelected = array_values(array_filter(
            $this->bulkSelected,
            fn ($id) => !in_array((int) $id, $visibleIds, true)
        ));
    }

    public function clearSelection()
    {
        $this->bulkSelected = [];
        $this->bulkQuantities = [];
    }

    /** Llena la cantidad de los seleccionados con todo su stock actual (consumo total) */
    public function fillSelectedWithStock()
    {
        $items = collect($this->items)->keyBy('id');

        foreach ($this->selectedIds() as $id) {
            if ($item = $items->get($id)) {
                $this->bulkQuantities[$id] = max(0, (float) $item->stock);
            }
        }
    }

    /** Resumen de lo seleccionado: cantidad de productos y costo estimado */
    public function bulkSummary(): array
    {
        $items = collect($this->items)->keyBy('id');
        $count = 0;
        $total = 0.0;

        foreach ($this->selectedIds() as $id) {
            $count++;
            $qty = $this->bulkQuantities[$id] ?? null;
            if (is_numeric($qty) && ($item = $items->get($id))) {
                $total += (float) $qty * (float) $item->average_cost;
            }
        }

        return ['count' => $count, 'total' => $total];
    }

    public function store()
    {
        if ($this->isBulk()) {
            return $this->storeBulk();
        }

        $rules = [
            'inventory_item_id' => 'required|exists:inventory_items,id',
            'type' => 'required|in:waste_out,employee_consumption_out,consumption_out,adjustment',
            'quantity' => 'required|numeric|min:0.0001',
            'reason_note' => 'required|min:5',
        ];

        if ($this->isIncrease()) {
            $rules['unit_cost'] = 'required|numeric|min:0';
        }

        $this->validate($rules);

        try {
            DB::transaction(function () {
                $item = InventoryItem::whereKey($this->inventory_item_id)->lockForUpdate()->first();

                $signedQuantity = $this->isIncrease() ? (float) $this->quantity : -(float) $this->quantity;

                if ($signedQuantity < 0 && ($item->stock + $signedQuantity) < 0) {
                    throw new \RuntimeException("No hay suficiente stock de \"{$item->name}\" para registrar esta salida.");
                }

                $unitCost = $this->isIncrease() ? (float) $this->unit_cost : (float) $item->average_cost;
                $newAverage = $signedQuantity > 0
                    ? $item->applyWeightedAverage($signedQuantity, $unitCost)
                    : $item->average_cost;

                $newStock = $item->stock + $signedQuantity;

                $item->update([
                    'stock' => $newStock,
                    'average_cost' => $newAverage,
                ]);

                InventoryMovement::create([
                    'inventory_item_id' => $item->id,
                    'type' => $this->type,
                    'quantity' => $signedQuantity,
                    'unit_cost' => $unitCost,
                    'balance_after' => $newStock,
                    'reason_note' => $this->reason_note,
                    'created_by' => Auth::id(),
                ]);
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('error', $e->getMessage());
            return;
        }

        $this->reloadItems();
        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    /**
     * Registra la salida por consumo de varios productos a la vez.
     * Todo o nada: si un producto no tiene stock suficiente no se registra ninguno.
     */
    protected function storeBulk()
    {
        $ids = $this->selectedIds();

        $rules = ['reason_note' => 'required|min:5'];
        $messages = [];
        $attributes = [];

        $names = collect($this->items)->keyBy('id');
        foreach ($ids as $id) {
            $rules["bulkQuantities.$id"] = 'required|numeric|min:0.0001';
            $attributes["bulkQuantities.$id"] = 'cantidad de "' . ($names->get($id)->name ?? $id) . '"';
        }

        if (empty($ids)) {
            $this->addError('bulkSelected', 'Seleccione al menos un producto.');
            return;
        }

        $this->validate($rules, $messages, $attributes);

        try {
            DB::transaction(function () use ($ids) {
                $items = InventoryItem::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');

                $insufficient = [];
                foreach ($ids as $id) {
                    $item = $items->get($id);
                    if (!$item) {
                        throw new \RuntimeException('Uno de los productos seleccionados ya no existe.');
                    }
                    if (($item->stock - (float) $this->bulkQuantities[$id]) < 0) {
                        $insufficient[] = $item->name . ' (stock: ' . number_format($item->stock, 2) . ')';
                    }
                }

                if (!empty($insufficient)) {
                    throw new \RuntimeException('No hay suficiente stock para: ' . implode(', ', $insufficient) . '. No se registró ninguna salida.');
                }

                foreach ($ids as $id) {
                    $item = $items->get($id);
                    $signedQuantity = -(float) $this->bulkQuantities[$id];
                    $newStock = $item->stock + $signedQuantity;

                    $item->update(['stock' => $newStock]);

                    InventoryMovement::create([
                        'inventory_item_id' => $item->id,
                        'type' => InventoryMovement::TYPE_CONSUMPTION_OUT,
                        'quantity' => $signedQuantity,
                        'unit_cost' => (float) $item->average_cost,
                        'balance_after' => $newStock,
                        'reason_note' => $this->reason_note,
                        'created_by' => Auth::id(),
                    ]);
                }
            });
        } catch (\RuntimeException $e) {
            $this->dispatch('error', $e->getMessage());
            return;
        }

        $this->reloadItems();
        $this->resetBulk();
        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    /** Recarga los productos para que el stock mostrado quede actualizado tras guardar */
    protected function reloadItems()
    {
        $this->items = InventoryItem::active()->with('baseUnit')->orderBy('name')->get();
    }
}
