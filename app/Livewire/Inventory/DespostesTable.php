<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryTransformation;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filters\SelectFilter;

class DespostesTable extends DataTableComponent
{
    protected $model = InventoryTransformation::class;

    protected $listeners = ['refreshDatatable' => '$refresh'];

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setDefaultSort('id', 'desc')
            ->setPerPage(25);
    }

    public function columns(): array
    {
        return [
            Column::make("Fecha", "event_date")
                ->sortable()
                ->format(fn($value) => $value->format('d/m/Y')),

            Column::make("Producto")
                ->label(fn($row) => e($row->sourceItem->name ?? '-')),

            Column::make("Proveedor")
                ->label(fn($row) => e($row->purchase->supplier->name ?? '-')),

            Column::make("Cantidad procesada")
                ->label(fn($row) => number_format($row->source_quantity, 2) . ' ' . ($row->sourceItem->baseUnit->abbreviation ?? '')),

            Column::make("Costo total", "total_cost")
                ->sortable()
                ->format(fn($value) => '$' . number_format($value, 2)),

            Column::make("Piezas")
                ->label(fn($row) => $row->details->count()),

            Column::make("Rendimiento")
                ->label(fn($row) => $this->yieldBadge($row))
                ->html(),

            Column::make("Estado")
                ->label(fn($row) => $row->status === 'voided'
                    ? '<span class="badge badge-secondary">Anulada</span>'
                    : '<span class="badge badge-success">Confirmada</span>')
                ->html(),

            Column::make("Acciones", "id")
                ->format(fn($value, $row) =>
                    view('inventory.transformations._actions', ['transformation' => $row, 'permissionPrefix' => 'despostes'])
                )->html(),
        ];
    }

    private function yieldBadge(InventoryTransformation $row): string
    {
        $assignedTotal = $row->assignedValueTotal();
        $percent = $row->total_cost > 0 ? ($assignedTotal / $row->total_cost) * 100 : 0;

        $class = $percent >= 100 ? 'badge-success' : 'badge-danger';

        $html = '<span class="badge ' . $class . '">' . number_format($percent, 0) . '%</span>';

        if ($percent < 100) {
            $html .= ' <small class="text-danger">⚠ por debajo de lo pagado</small>';
        }

        return $html;
    }

    public function filters(): array
    {
        return [
            SelectFilter::make('Proveedor', 'supplier_id')
                ->options(['' => 'Todos'] + Supplier::pluck('name', 'id')->toArray())
                ->filter(fn($builder, $value) => $value
                    ? $builder->whereHas('purchase', fn($q) => $q->where('supplier_id', $value))
                    : null),
        ];
    }

    public function builder(): Builder
    {
        return InventoryTransformation::query()
            ->select('inventory_transformations.*')
            ->where('type', InventoryTransformation::TYPE_DESPOSTE)
            ->with('sourceItem.baseUnit', 'purchase.supplier', 'details');
    }
}
