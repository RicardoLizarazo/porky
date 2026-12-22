<?php

namespace App\Livewire;

use App\Models\DeliveryPaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class DeliveryPaymentMethodsTable extends DataTableComponent
{
    protected $model = DeliveryPaymentMethod::class;

    protected $listeners = [
        'refreshDatatable' => '$refresh'
    ];

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setDefaultSort('sort_order', 'asc')
            ->setPerPage(25)
            ->setSearchEnabled()
            ->setTableWrapperAttributes([
                'class' => 'table-responsive shadow-sm'
            ])
            ->setTdAttributes(fn() => [
                'class' => 'align-middle'
            ])
            ->setThAttributes(fn() => [
                'class' => 'text-uppercase small'
            ]);
    }

    public function columns(): array
    {
        return [
            Column::make('Orden', 'sort_order')
                ->sortable(),

            Column::make('Medio de pago', 'name')
                ->sortable()
                ->searchable()
                ->format(fn($value) => '<span class="font-weight-bold">' . e($value) . '</span>')
                ->html(),

            Column::make('Estado', 'is_active')
                ->sortable()
                ->format(fn($value) => $value
                    ? '<span class="badge badge-success">Activo</span>'
                    : '<span class="badge badge-danger">Inactivo</span>')
                ->html(),

            Column::make('Domicilios')
                ->label(fn($row) => number_format($this->orderCounts()[$row->id] ?? 0, 0, ',', '.')),

            Column::make('Fecha creación', 'created_at')
                ->sortable()
                ->format(fn($value, $row) => $row->created_at?->format('d/m/Y H:i')),

            Column::make('Acciones', 'id')
                ->format(fn($value, $row) =>
                    '<div class="table-actions">' .
                    view('restaurante.delivery-payment-methods.actions', ['method' => $row]) .
                    '</div>'
                )
                ->html(),
        ];
    }

    public function query(): Builder
    {
        return DeliveryPaymentMethod::query();
    }

    /** Domicilios por medio de pago (la tabla reemplaza el select, así que va aparte). */
    private function orderCounts(): array
    {
        return $this->orderCounts ??= DB::table('order_delivery_payments')
            ->groupBy('delivery_payment_method_id')
            ->pluck(DB::raw('count(*)'), 'delivery_payment_method_id')
            ->all();
    }

    private ?array $orderCounts = null;
}
