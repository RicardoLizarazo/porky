<?php

namespace App\Livewire;

use App\Models\DiningTable;
use App\Models\Order;
use App\Models\StatusOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filters\SelectFilter;
use Rappasoft\LaravelLivewireTables\Views\Filters\DateFilter;

class OrdersTable extends DataTableComponent
{
    protected $model = Order::class;

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setDefaultSort('created_at', 'desc')
            ->setPerPage(25)
            ->setSearchEnabled()
            ->setTableWrapperAttributes([
                'class' => 'table-responsive shadow-sm'
            ])
            ->setTdAttributes(fn () => [
                'class' => 'align-middle'
            ])
            ->setThAttributes(fn () => [
                'class' => 'text-uppercase small'
            ]);
    }

    public function columns(): array
    {
        return [

            Column::make("ID", "id")
                ->sortable(),

            Column::make("Cliente", "customer_id")
                ->label(function($row) {
                    $customer = $row->customer;

                    $name = $customer?->name ?? 'N/A';
                    $address = $customer?->full_address ?? 'Sin dirección';

                    return '
                        <strong>' . e($name) . '</strong><br>
                        <small class="text-muted">' . e($address) . '</small>
                    ';
                })
                ->html()
                ->searchable(function (Builder $query, $searchTerm) {

                    $cleanSearch = preg_replace('/\D/', '', $searchTerm);

                    $query->orWhereHas('customer', function ($q) use ($searchTerm, $cleanSearch) {

                        $q->where('name', 'like', "%{$searchTerm}%")
                        ->orWhere('email', 'like', "%{$searchTerm}%");

                        if (!empty($cleanSearch)) {
                            $q->orWhere('telephone', 'like', "%{$cleanSearch}%");
                        }

                    });

                }),

            // TIPO PEDIDO
            Column::make("Tipo")
                ->label(function ($row) {
                    // Pedido web: comportamiento actual
                    if (! $row->table_id) {
                        return e($row->type?->name ?? 'N/A');
                    }

                    // Pedido de mesa: mesa + piso
                    $mesa = $row->diningTable?->name ?? 'Mesa ' . $row->table_id;
                    $piso = $row->floor?->name;

                    $html = '<strong><i class="fas fa-utensils mr-1"></i>' . e($mesa) . '</strong>';

                    if ($piso) {
                        $html .= '<br><small class="text-muted">' . e($piso) . '</small>';
                    }

                    return $html;
                })
                ->html(),

            // TOTAL
            Column::make("Total")
                ->label(fn($row) => '$ ' . number_format($row->total, 0, ',', '.'))
                ->sortable(),

            // ITEMS (desde relacion)
            Column::make("Items")
            ->label(fn($row) => $row->total_items ?? 0),

            // DOMICILIARIO
            Column::make("Domiciliario")
                ->label(fn($row) => $row->delivery_name),

            // ESTADO (YA TIENES ACCESSOR)
            Column::make("Estado")
                ->label(fn($row) => 
                    '<span class="badge badge-' . $row->status_badge['color'] . '">' 
                    . $row->status_badge['name'] . 
                    '</span>'
                )
                ->html(),

            // FECHA DE CREACION
            Column::make("Creado", "created_at")
                ->format(function ($value, $row) {
                    if (! $row->created_at) {
                        return '<small class="text-muted">Sin registro</small>';
                    }

                    return $row->created_at->format('d/m/Y H:i');
                })
                ->html()
                ->sortable(),

            // ACCIONES
            Column::make("Acciones", "id")
                ->format(fn($value, $row) =>
                    view('orders.actions', compact('row'))->render()
                )
                ->html(),
        ];
    }

    public function query(): Builder
    {
        return Order::query()
            ->select('orders.*')
            ->with([
                'customer',
                'status',
                'delivery',
                'type',
            ])
            ->withCount('details');
    }

    public function filters(): array
    {
        $origin = $this->filterComponents['origin'] ?? 'web';

        $domiciliario = SelectFilter::make('Domiciliario')
            ->options(['' => 'Todos'] + $this->usersWithOrders('delivery_user_id'))
            ->filter(fn($builder, $value) => $value ? $builder->where('orders.delivery_user_id', $value) : null);

        $mesa = SelectFilter::make('Mesa')
            ->options(['' => 'Todos'] + $this->tableOptions())
            ->filter(fn($builder, $value) => $value ? $builder->where('orders.table_id', $value) : null);

        // El mesero es el usuario que abrió la mesa (orders.user_id), igual que en WaiterSalesExport
        $mesero = SelectFilter::make('Mesero')
            ->options(['' => 'Todos'] + $this->usersWithOrders('user_id', onlyTables: true))
            ->filter(fn($builder, $value) => $value ? $builder->where('orders.user_id', $value) : null);

        // Domicilios solo filtran por domiciliario; mesas por mesa y mesero
        if ($origin === 'mesa') {
            $domiciliario->hiddenFromAll();
        }

        if ($origin === 'web') {
            $mesa->hiddenFromAll();
            $mesero->hiddenFromAll();
        }

        return [

            // La opción "Todos" no puede ser '' porque rappasoft la trata como vacía y vuelve al default
            SelectFilter::make('Origen', 'origin')
                ->options([
                    'todos' => 'Todos',
                    'web'   => 'Web / Domicilio',
                    'mesa'  => 'Mesas',
                ])
                ->setFilterDefaultValue('web')
                ->filter(function (Builder $builder, string $value) {
                    match ($value) {
                        'mesa'  => $builder->whereNotNull('orders.table_id'),
                        'web'   => $builder->whereNull('orders.table_id'),
                        default => null,
                    };
                }),

            SelectFilter::make('Estado')
                ->options(['' => 'Todos'] + StatusOrder::pluck('name', 'id')->toArray())
                ->filter(fn($builder, $value) => $value ? $builder->where('orders.status_id', $value) : null),

            $domiciliario,
            $mesa,
            $mesero,

            // Los pedidos de mesa no guardan ordered_at, se usa created_at como respaldo
            DateFilter::make('Desde')
                ->filter(fn($builder, $value) => $value ? $builder->whereRaw('DATE(COALESCE(orders.ordered_at, orders.created_at)) >= ?', [$value]) : null),

            DateFilter::make('Hasta')
                ->filter(fn($builder, $value) => $value ? $builder->whereRaw('DATE(COALESCE(orders.ordered_at, orders.created_at)) <= ?', [$value]) : null),
        ];
    }

    /**
     * Hook de rappasoft: al cambiar el origen se limpian los filtros que
     * no aplican y se reconstruye la lista para mostrar/ocultar los que sí.
     */
    public function filterUpdated(string $filter, $value): void
    {
        if ($filter !== 'origin') {
            return;
        }

        if ($value === 'mesa') {
            $this->resetFilter('domiciliario');
        }

        if ($value === 'web') {
            $this->resetFilter('mesa');
            $this->resetFilter('mesero');
        }

        $this->filterCollection = null;
    }

    // Solo usuarios que tienen pedidos asociados en la columna indicada
    protected function usersWithOrders(string $column, bool $onlyTables = false): array
    {
        $ids = DB::table('orders')
            ->whereNotNull($column)
            ->when($onlyTables, fn($q) => $q->whereNotNull('table_id'))
            ->distinct()
            ->select($column);

        return User::whereIn('id', $ids)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    // Mesas agrupadas por piso
    protected function tableOptions(): array
    {
        return DiningTable::with('floor')
            ->orderBy('floor_id')
            ->orderBy('name')
            ->get()
            ->groupBy(fn($table) => $table->floor?->name ?? 'Sin piso')
            ->map(fn($tables) => $tables->pluck('name', 'id')->toArray())
            ->toArray();
    }
}
