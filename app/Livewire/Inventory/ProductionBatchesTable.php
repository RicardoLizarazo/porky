<?php

namespace App\Livewire\Inventory;

use App\Models\ProductionBatch;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class ProductionBatchesTable extends DataTableComponent
{
    protected $model = ProductionBatch::class;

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
            Column::make("Fecha", "batch_date")
                ->sortable()
                ->format(fn($value) => $value->format('d/m/Y')),

            Column::make("Producto")
                ->label(fn($row) => e($row->outputItem->name ?? '-')),

            Column::make("Cantidad producida", "quantity_produced")
                ->sortable()
                ->format(fn($value, $row) => number_format($value, 2) . ' ' . ($row->outputItem->baseUnit->abbreviation ?? '')),

            Column::make("Costo total", "total_cost")
                ->sortable()
                ->format(fn($value) => '$' . number_format($value, 2)),

            Column::make("Costo por unidad", "unit_cost")
                ->sortable()
                ->format(fn($value) => '$' . number_format($value, 2)),

            Column::make("Insumos")
                ->label(fn($row) => $row->ingredients->count()),

            Column::make("Registrado por")
                ->label(fn($row) => e($row->createdBy->name ?? '-')),

            Column::make("Estado")
                ->label(fn($row) => $row->status === 'voided'
                    ? '<span class="badge badge-secondary">Anulada</span>'
                    : '<span class="badge badge-success">Confirmada</span>')
                ->html(),

            Column::make("Acciones", "id")
                ->format(fn($value, $row) =>
                    view('inventory.production-batches._actions', ['batch' => $row])
                )->html(),
        ];
    }

    public function builder(): Builder
    {
        return ProductionBatch::query()
            ->select('production_batches.*')
            ->with('outputItem.baseUnit', 'ingredients', 'createdBy');
    }
}
