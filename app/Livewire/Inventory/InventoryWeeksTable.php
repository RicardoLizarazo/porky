<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryWeek;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class InventoryWeeksTable extends DataTableComponent
{
    protected $model = InventoryWeek::class;

    protected $listeners = ['refreshDatatable' => '$refresh'];

    public function configure(): void
    {
        // El orden va en builder(): setDefaultSort('start_date') no aplica
        // porque "Semana" es una columna calculada, no un campo ordenable, y
        // la tabla terminaba saliendo por id.
        $this->setPrimaryKey('id')
            ->setPaginationEnabled()
            ->setPerPageAccepted([10, 25, 50])
            ->setPerPage(10);
    }

    public function columns(): array
    {
        return [
            Column::make("Semana")
                ->label(fn($row) => $row->start_date->format('d/m/Y') . ' — ' . $row->end_date->format('d/m/Y')
                    . (now()->between($row->start_date->copy()->startOfDay(), $row->end_date->copy()->endOfDay())
                        ? ' <span class="badge badge-info">Actual</span>'
                        : ''))
                ->html(),

            Column::make("Estado", "status")
                ->format(fn($value) =>
                    $value === 'closed'
                        ? '<span class="badge badge-success">Cerrada</span>'
                        : '<span class="badge badge-warning">Abierta</span>'
                )->html(),

            Column::make("Productos con diferencia")
                ->label(fn($row) => (int) $row->counted_with_difference),

            Column::make("Valor de la diferencia")
                ->label(fn($row) => '$' . number_format((float) $row->difference_value, 2)),

            Column::make("Cerrada por")
                ->label(fn($row) => e($row->closedBy->name ?? '-')),

            Column::make("Acciones", "id")
                ->format(fn($value, $row) =>
                    view('inventory.inventory-weeks.actions', ['week' => $row])
                )->html(),
        ];
    }

    public function builder(): Builder
    {
        return InventoryWeek::query()
            ->select('inventory_weeks.*')
            ->selectSub(
                DB::table('inventory_week_counts')
                    ->selectRaw('COUNT(*)')
                    ->whereColumn('inventory_week_counts.inventory_week_id', 'inventory_weeks.id')
                    ->whereNotNull('counted_quantity')
                    ->whereColumn('counted_quantity', '!=', 'system_quantity'),
                'counted_with_difference'
            )
            ->selectSub(
                DB::table('inventory_week_counts')
                    ->selectRaw('COALESCE(SUM((counted_quantity - system_quantity) * unit_cost), 0)')
                    ->whereColumn('inventory_week_counts.inventory_week_id', 'inventory_weeks.id')
                    ->whereNotNull('counted_quantity'),
                'difference_value'
            )
            ->with('closedBy')
            ->orderByDesc('inventory_weeks.start_date');
    }
}
