<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\Purchase;
use App\Models\PurchaseDetail;
use App\Models\Supplier;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryTransformation;
use App\Services\Inventory\InventoryTransformationService;
use App\Livewire\Inventory\Concerns\HasUnitOptions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Validate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

class Purchases extends Component
{
    use HasUnitOptions;

    #[Locked]
    public $purchase_id;

    #[Locked]
    public $status;

    #[Validate('required|exists:suppliers,id')]
    public $supplier_id;

    #[Validate('required|max:100')]
    public $invoice_number;

    #[Validate('required|date')]
    public $purchase_date;

    #[Validate('nullable')]
    public $notes;

    public $details = [];

    public $suppliers = [];
    public $supplierItems = [];

    #[Locked]
    public $voidedAt;

    #[Locked]
    public $voidedByName;

    /** true cuando el modal se abre sólo para consulta (compra confirmada) */
    public $readOnly = false;

    /** Productos de la compra copiada que el proveedor ya no tiene asociados */
    public $copyMissingItems = [];

    /** checkboxes por línea de la compra, para elegir qué productos mermar de una vez */
    public $mermaSelected = [];

    public $mermaRows = [];
    public $mermaDate;
    public $allItems = [];

    public function mount()
    {
        if (!Auth::user()?->can('purchases.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->suppliers = Supplier::active()->orderBy('name')->get();
        $this->purchase_date = now()->format('Y-m-d');
    }

    public function render()
    {
        return view('inventory.purchases.index', [
            'formTotal' => collect($this->details)->sum(fn($d) =>
                (float) ($d['quantity'] ?? 0) * (float) ($d['unit_cost'] ?? 0)
            ),
        ]);
    }

    public function resetInput()
    {
        $this->reset([
            'purchase_id', 'status', 'supplier_id', 'invoice_number',
            'purchase_date', 'notes', 'details', 'supplierItems', 'readOnly',
            'voidedAt', 'voidedByName', 'mermaSelected', 'mermaRows', 'copyMissingItems',
        ]);

        $this->purchase_date = now()->format('Y-m-d');
        $this->resetValidation();
    }

    public function updatedSupplierId($value)
    {
        $this->loadSupplierItems($value);
        $this->details = [];
        $this->copyMissingItems = [];

        if ($value) {
            $this->addDetail();
        }
    }

    private function loadSupplierItems($supplierId)
    {
        $this->supplierItems = $supplierId
            ? Supplier::find($supplierId)?->inventoryItems()->with('baseUnit', 'itemUnits.unit')->get() ?? []
            : [];
    }

    public function unitOptionsForItem($itemId)
    {
        $item = collect($this->supplierItems)->firstWhere('id', (int) $itemId);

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

    /**
     * Equivalencia en vivo de una línea, para que el usuario compruebe que
     * la cantidad/costo que escribió tiene sentido antes de guardar (ej.
     * "1 Kilogramo = 1.000 Gramo" y "$4.000/Kilogramo = $4/Gramo").
     */
    public function baseEquivalence($itemId, $unitId, $quantity, $unitCost)
    {
        $item = collect($this->supplierItems)->firstWhere('id', (int) $itemId);

        if (!$item || !$unitId) {
            return null;
        }

        try {
            $factor = $item->factorToBase((int) $unitId);
        } catch (\InvalidArgumentException $e) {
            return null;
        }

        // en la propia unidad base no hay nada que traducir
        if ((int) $unitId === (int) $item->base_unit_id) {
            return null;
        }

        $baseAbbr = $item->baseUnit->abbreviation ?? '';

        return [
            'quantity' => $quantity !== '' && $quantity !== null ? ((float) $quantity * $factor) : null,
            'unit_cost' => $unitCost !== '' && $unitCost !== null ? ((float) $unitCost / $factor) : null,
            'base_abbr' => $baseAbbr,
        ];
    }

    #[On('create')]
    public function create()
    {
        $this->resetInput();
        $this->addDetail();
        $this->dispatch('open-create-modal');
    }

    /**
     * Abre el modal de creación precargado con el proveedor y las líneas de
     * una compra ya existente (plantilla) — para pedidos que siempre llevan
     * los mismos productos/cantidades al mismo proveedor (ej. icopores).
     * No toca la compra original; es sólo un punto de partida para una
     * compra NUEVA en borrador, que todavía se puede ajustar antes de
     * guardar. El número de factura siempre queda en blanco a propósito.
     */
    #[On('duplicate')]
    public function duplicate($id)
    {
        $source = Purchase::with('details.inventoryItem')->findOrFail($id);

        $this->resetInput();

        $this->supplier_id = $source->supplier_id;
        $this->notes = $source->notes;
        $this->loadSupplierItems($source->supplier_id);

        // Solo se copian los productos que el proveedor tiene asociados hoy.
        // Si se le cambiaron (p. ej. "Callo de Res" por "Callo Crudo"), la
        // línea queda con cantidad y costo pero sin producto: el selector no
        // lo mostraría y se guardaría sin que el usuario lo viera.
        $available = collect($this->supplierItems)->keyBy('id');
        $missing = [];

        $this->details = $source->details->map(function ($d) use ($available, &$missing) {
            $item = $available->get($d->inventory_item_id);

            if (!$item) {
                $missing[] = $d->inventoryItem->name ?? ('Producto #' . $d->inventory_item_id);
            }

            $unitIds = $item ? collect($this->unitOptionsForItem($item->id))->pluck('id')->map(fn ($id) => (int) $id) : collect();

            return [
                'inventory_item_id' => $item ? $d->inventory_item_id : '',
                'unit_id' => $unitIds->contains((int) $d->unit_id) ? $d->unit_id : '',
                'quantity' => $d->quantity,
                'unit_cost' => $d->unit_cost,
            ];
        })->toArray();

        $this->copyMissingItems = array_values(array_unique(array_map('trim', $missing)));

        $this->dispatch('open-create-modal');
    }

    /**
     * Abre un modal para registrar la merma de varios productos de esta
     * misma compra de una sola vez — evita tener que ir uno por uno al
     * módulo de Merma, re-buscando la factura cada vez. Cada producto
     * marcado se convierte en su propia transformación de merma
     * (independiente, anulable por separado), usando el mismo
     * InventoryTransformationService de siempre.
     */
    public function openBatchMerma()
    {
        $this->mermaRows = collect($this->details)
            ->filter(fn ($row, $i) => !empty($this->mermaSelected[$i]) && !empty($row['inventory_item_id']))
            ->map(function ($row) {
                $item = collect($this->supplierItems)->firstWhere('id', (int) $row['inventory_item_id']);
                $factor = $item ? $item->factorToBase((int) $row['unit_id']) : 1;
                $baseQty = (float) $row['quantity'] * $factor;

                return [
                    'source_inventory_item_id' => $row['inventory_item_id'],
                    'source_item_name' => $item->name ?? '-',
                    'source_unit_abbr' => $item->baseUnit->abbreviation ?? '',
                    'source_quantity' => round($baseQty, 4),
                    'source_unit_id' => $item->base_unit_id ?? null,
                    'output_inventory_item_id' => $row['inventory_item_id'],
                    'output_percent' => '',
                    'reason' => 'limpieza',
                    'notes' => '',
                ];
            })
            ->values()
            ->toArray();

        if (empty($this->mermaRows)) {
            $this->dispatch('error', 'Selecciona al menos un producto para registrar la merma.');
            return;
        }

        $this->mermaDate = now()->format('Y-m-d');
        $this->allItems = InventoryItem::active()->with(['baseUnit', 'itemUnits.unit'])->orderBy('name')->get();

        $this->dispatch('open-batch-merma-modal');
    }

    public function removeMermaRow($index)
    {
        unset($this->mermaRows[$index]);
        $this->mermaRows = array_values($this->mermaRows);
    }

    private function mermaRowSourceQuantityBase($index): float
    {
        if (!isset($this->mermaRows[$index])) {
            return 0;
        }

        $row = $this->mermaRows[$index];

        return $this->toBaseQuantity($row['source_inventory_item_id'], $this->allItems, $row['source_unit_id'], $row['source_quantity']);
    }

    public function mermaRowOutputQuantity($index): float
    {
        if (!isset($this->mermaRows[$index]) || !$this->mermaRows[$index]['output_percent']) {
            return 0;
        }

        $row = $this->mermaRows[$index];

        return $this->mermaRowSourceQuantityBase($index) * (float) $row['output_percent'] / 100;
    }

    public function mermaRowRecoveredCost($index): float
    {
        if (!isset($this->mermaRows[$index])) {
            return 0;
        }

        $row = $this->mermaRows[$index];
        $sourceItem = collect($this->allItems)->firstWhere('id', (int) $row['source_inventory_item_id']);
        $outputQuantity = $this->mermaRowOutputQuantity($index);

        if (!$sourceItem || $outputQuantity <= 0) {
            return 0;
        }

        return ($this->mermaRowSourceQuantityBase($index) * $sourceItem->average_cost) / $outputQuantity;
    }

    public function storeBatchMerma($forceDuplicate = false)
    {
        $this->validate([
            'mermaDate' => 'required|date',
            'mermaRows' => 'required|array|min:1',
            'mermaRows.*.source_quantity' => 'required|numeric|min:0.0001',
            'mermaRows.*.source_unit_id' => 'required|exists:units,id',
            'mermaRows.*.output_inventory_item_id' => 'required|exists:inventory_items,id',
            'mermaRows.*.output_percent' => 'required|numeric|min:0.01|max:100',
            'mermaRows.*.reason' => 'required|in:limpieza,danado,vencido,otro',
        ]);

        if (!$forceDuplicate) {
            $duplicates = collect($this->mermaRows)
                ->filter(fn ($row) => InventoryTransformation::where('type', InventoryTransformation::TYPE_MERMA)
                    ->where('source_inventory_item_id', $row['source_inventory_item_id'])
                    ->where('event_date', $this->mermaDate)
                    ->where('status', '!=', InventoryTransformation::STATUS_VOIDED)
                    ->exists())
                ->pluck('source_item_name')
                ->unique()
                ->values();

            if ($duplicates->isNotEmpty()) {
                $this->dispatch('confirmDuplicateMerma', ['products' => $duplicates->implode(', ')]);
                return;
            }
        }

        $service = new InventoryTransformationService();

        DB::transaction(function () use ($service) {
            foreach ($this->mermaRows as $index => $row) {
                $sourceQuantityBase = $this->mermaRowSourceQuantityBase($index);
                $outputQuantity = $sourceQuantityBase * (float) $row['output_percent'] / 100;

                $service->create([
                    'type' => InventoryTransformation::TYPE_MERMA,
                    'source_inventory_item_id' => $row['source_inventory_item_id'],
                    'source_quantity' => $sourceQuantityBase,
                    'purchase_id' => null,
                    'reason' => $row['reason'],
                    'event_date' => $this->mermaDate,
                    'notes' => $row['notes'] ?: null,
                    'created_by' => Auth::id(),
                    'outputs' => [
                        [
                            'output_inventory_item_id' => $row['output_inventory_item_id'],
                            'quantity' => $outputQuantity,
                            'assigned_value' => 1,
                        ],
                    ],
                ]);
            }
        });

        $this->mermaSelected = [];
        $this->mermaRows = [];

        $this->dispatch('batchMermaStored');
    }

    public function addDetail()
    {
        $this->details[] = [
            'inventory_item_id' => '',
            'unit_id' => '',
            'quantity' => '',
            'unit_cost' => '',
        ];
    }

    public function removeDetail($index)
    {
        unset($this->details[$index]);
        $this->details = array_values($this->details);
    }

    private function detailsValidationRules(): array
    {
        return [
            'supplier_id' => 'required|exists:suppliers,id',
            'invoice_number' => 'required|max:100',
            'purchase_date' => 'required|date',
            'details' => 'required|array|min:1',
            'details.*.inventory_item_id' => 'required|exists:inventory_items,id',
            'details.*.unit_id' => 'required|exists:units,id',
            'details.*.quantity' => 'required|numeric|min:0.0001',
            'details.*.unit_cost' => 'required|numeric|min:0',
        ];
    }

    public function store()
    {
        $this->validate($this->detailsValidationRules());

        try {
            DB::transaction(function () {
                $purchase = Purchase::create([
                    'supplier_id' => $this->supplier_id,
                    'invoice_number' => $this->invoice_number,
                    'purchase_date' => $this->purchase_date,
                    'status' => Purchase::STATUS_DRAFT,
                    'notes' => $this->notes,
                    'created_by' => Auth::id(),
                    'total' => 0,
                ]);

                $this->saveDetails($purchase);
            });

            $this->dispatch('store');
            $this->dispatch('refreshDatatable');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->dispatch('error', 'Ya existe una compra registrada con ese número de factura para este proveedor.');
        }
    }

    private function saveDetails(Purchase $purchase)
    {
        $purchase->details()->delete();

        $total = 0;

        foreach ($this->details as $row) {
            $item = InventoryItem::findOrFail($row['inventory_item_id']);
            $factor = $item->factorToBase((int) $row['unit_id']);

            $quantity = (float) $row['quantity'];
            $unitCost = (float) $row['unit_cost'];
            $baseQuantity = $quantity * $factor;
            $subtotal = $quantity * $unitCost;

            $purchase->details()->create([
                'inventory_item_id' => $item->id,
                'unit_id' => $row['unit_id'],
                'quantity' => $quantity,
                'unit_cost' => $unitCost,
                'base_quantity' => $baseQuantity,
                'subtotal' => $subtotal,
            ]);

            $total += $subtotal;
        }

        $purchase->update(['total' => $total]);
    }

    #[On('edit')]
    public function edit($id)
    {
        $purchase = Purchase::with('details')->findOrFail($id);

        if ($purchase->status !== Purchase::STATUS_DRAFT) {
            $this->show($id);
            return;
        }

        $this->resetInput();
        $this->fillFromPurchase($purchase);
        $this->readOnly = false;

        $this->dispatch('open-edit-modal');
    }

    #[On('view')]
    public function show($id)
    {
        $this->resetInput();

        $purchase = Purchase::with('details', 'voidedBy')->findOrFail($id);

        $this->fillFromPurchase($purchase);
        $this->readOnly = true;

        $this->dispatch('open-edit-modal');
    }

    private function fillFromPurchase(Purchase $purchase)
    {
        $this->purchase_id = $purchase->id;
        $this->status = $purchase->status;
        $this->supplier_id = $purchase->supplier_id;
        $this->invoice_number = $purchase->invoice_number;
        $this->purchase_date = $purchase->purchase_date->format('Y-m-d');
        $this->notes = $purchase->notes;
        $this->voidedAt = $purchase->voided_at?->format('d/m/Y H:i');
        $this->voidedByName = $purchase->voidedBy->name ?? null;

        $this->loadSupplierItems($purchase->supplier_id);

        $this->details = $purchase->details->map(fn($d) => [
            'inventory_item_id' => $d->inventory_item_id,
            'unit_id' => $d->unit_id,
            'quantity' => $d->quantity,
            'unit_cost' => $d->unit_cost,
        ])->toArray();
    }

    public function update()
    {
        $purchase = Purchase::findOrFail($this->purchase_id);

        if ($purchase->status !== Purchase::STATUS_DRAFT) {
            $this->dispatch('error', 'Esta compra ya fue confirmada y no se puede editar.');
            return;
        }

        $this->validate($this->detailsValidationRules());

        try {
            DB::transaction(function () use ($purchase) {
                $purchase->update([
                    'supplier_id' => $this->supplier_id,
                    'invoice_number' => $this->invoice_number,
                    'purchase_date' => $this->purchase_date,
                    'notes' => $this->notes,
                ]);

                $this->saveDetails($purchase);
            });

            $this->dispatch('update');
            $this->dispatch('refreshDatatable');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->dispatch('error', 'Ya existe una compra registrada con ese número de factura para este proveedor.');
        }
    }

    public function confirm($id)
    {
        $purchase = Purchase::with('details')->findOrFail($id);

        if ($purchase->status !== Purchase::STATUS_DRAFT) {
            $this->dispatch('error', 'Esta compra ya fue confirmada.');
            return;
        }

        if ($purchase->details->isEmpty()) {
            $this->dispatch('error', 'La compra no tiene líneas registradas.');
            return;
        }

        DB::transaction(function () use ($purchase) {
            foreach ($purchase->details as $detail) {
                $item = InventoryItem::whereKey($detail->inventory_item_id)->lockForUpdate()->first();

                $unitCostBase = $detail->base_quantity > 0
                    ? $detail->subtotal / $detail->base_quantity
                    : 0;

                $newAverage = $item->applyWeightedAverage($detail->base_quantity, $unitCostBase);
                $newStock = $item->stock + $detail->base_quantity;

                $item->update([
                    'stock' => $newStock,
                    'average_cost' => $newAverage,
                ]);

                InventoryMovement::create([
                    'inventory_item_id' => $item->id,
                    'type' => InventoryMovement::TYPE_PURCHASE_IN,
                    'quantity' => $detail->base_quantity,
                    'unit_cost' => $unitCostBase,
                    'balance_after' => $newStock,
                    'reference_id' => $purchase->id,
                    'reference_type' => Purchase::class,
                    'created_by' => Auth::id(),
                ]);

                DB::table('supplier_inventory_item')->updateOrInsert(
                    ['supplier_id' => $purchase->supplier_id, 'inventory_item_id' => $item->id],
                    ['last_price' => $unitCostBase, 'updated_at' => now()]
                );
            }

            $purchase->update([
                'status' => Purchase::STATUS_CONFIRMED,
                'confirmed_at' => now(),
                'confirmed_by' => Auth::id(),
            ]);
        });

        $this->dispatch('confirmed');
        $this->dispatch('refreshDatatable');
    }

    public function delete($id)
    {
        $purchase = Purchase::findOrFail($id);

        if ($purchase->status !== Purchase::STATUS_DRAFT) {
            $this->dispatch('error', 'Sólo se pueden eliminar compras en borrador.');
            return;
        }

        $purchase->delete();
        $this->dispatch('refreshDatatable');
    }

    /**
     * Anula una compra ya confirmada: revierte el stock y, si nada más tocó
     * ese producto desde entonces, también deshace exactamente el efecto que
     * tuvo sobre el costo promedio ponderado (no sólo el stock) — a
     * diferencia de la devolución a proveedor, que sólo descuenta stock.
     * Igual que en Desposte/Merma, el registro original nunca se edita ni se
     * borra: queda la compra tal cual, marcada como anulada, más el
     * contra-movimiento trazable en el kardex.
     */
    public function anular($id)
    {
        if (!Auth::user()?->can('purchases.void')) {
            abort(403, 'No tienes permiso para anular compras.');
        }

        $purchase = Purchase::with('details')->findOrFail($id);

        if ($purchase->status !== Purchase::STATUS_CONFIRMED) {
            $this->dispatch('error', 'Sólo se pueden anular compras confirmadas.');
            return;
        }

        try {
            DB::transaction(function () use ($purchase) {
                foreach ($purchase->details as $detail) {
                    $item = InventoryItem::whereKey($detail->inventory_item_id)->lockForUpdate()->first();

                    if ($item->stock < $detail->base_quantity) {
                        throw new \RuntimeException(
                            "No se puede anular: \"{$item->name}\" ya tiene menos stock disponible ({$item->stock}) que lo que entró en esta compra ({$detail->base_quantity}) — probablemente ya se vendió, se usó en una receta o se transformó."
                        );
                    }

                    $lastMovement = InventoryMovement::where('inventory_item_id', $item->id)
                        ->orderByDesc('id')
                        ->first();

                    $isLastMovementThisPurchase = $lastMovement
                        && $lastMovement->reference_type === Purchase::class
                        && $lastMovement->reference_id === $purchase->id
                        && $lastMovement->type === InventoryMovement::TYPE_PURCHASE_IN;

                    if (!$isLastMovementThisPurchase) {
                        throw new \RuntimeException(
                            "No se puede anular: \"{$item->name}\" ya tuvo otro movimiento de inventario después de esta compra (otra compra, venta, ajuste, etc.) — el costo promedio ya cambió y no se puede recalcular con precisión. Corrígelo manualmente con un ajuste de inventario."
                        );
                    }
                }

                foreach ($purchase->details as $detail) {
                    $item = InventoryItem::whereKey($detail->inventory_item_id)->lockForUpdate()->first();

                    $unitCostBase = $detail->base_quantity > 0
                        ? $detail->subtotal / $detail->base_quantity
                        : 0;

                    $newStock = $item->stock - $detail->base_quantity;
                    $newAverage = $newStock > 0
                        ? (($item->stock * $item->average_cost) - ($detail->base_quantity * $unitCostBase)) / $newStock
                        : 0;

                    $item->update(['stock' => $newStock, 'average_cost' => $newAverage]);

                    InventoryMovement::create([
                        'inventory_item_id' => $item->id,
                        'type' => InventoryMovement::TYPE_PURCHASE_VOID_OUT,
                        'quantity' => -$detail->base_quantity,
                        'unit_cost' => $unitCostBase,
                        'balance_after' => $newStock,
                        'reference_id' => $purchase->id,
                        'reference_type' => Purchase::class,
                        'created_by' => Auth::id(),
                    ]);
                }

                $purchase->update([
                    'status' => Purchase::STATUS_VOIDED,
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
