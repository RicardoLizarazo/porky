<?php
// app/Livewire/RestaurantReports/OrderTypeReport.php

namespace App\Livewire\RestaurantReports;

use Livewire\Component;
use Illuminate\Support\Facades\DB;
use App\Livewire\RestaurantReports\Concerns\HasReportFilters;
use App\Exports\OrderTypeSalesExport;
use Maatwebsite\Excel\Facades\Excel;

class OrderTypeReport extends Component
{
    use HasReportFilters;

    public $salesByType = [];

    public $paymentMethods = [];

    public function mount()
    {
        $this->mountFilters();
        $this->loadReport();
    }

    public function loadReport()
    {
        // 1. Métodos de pago existentes en el rango filtrado (dinámico)
        $this->paymentMethods = DB::table('cash_payments')
            ->join('orders', 'cash_payments.order_id', '=', 'orders.id')
            ->where('orders.is_paid', 1)
            ->when($this->location_id, fn($q) => $q->where('orders.location_id', $this->location_id))
            ->when($this->floor_id, fn($q) => $q->where('orders.floor_id', $this->floor_id))
            ->whereBetween('orders.created_at', $this->getDateRange())
            ->distinct()
            ->pluck('cash_payments.payment_method')
            ->filter()
            ->sort()
            ->values()
            ->toArray();

        // 2. Base: pedidos por tipo de pedido
        $types = DB::table('orders')
            ->leftJoin('type_orders', 'orders.type_id', '=', 'type_orders.id')
            ->select(
                'type_orders.id as type_id',
                'type_orders.name as type_name',
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('SUM(orders.total) as total')
            )
            ->where('orders.is_paid', 1)
            ->when($this->location_id, fn($q) => $q->where('orders.location_id', $this->location_id))
            ->when($this->floor_id, fn($q) => $q->where('orders.floor_id', $this->floor_id))
            ->whereBetween('orders.created_at', $this->getDateRange())
            ->groupBy('type_orders.id', 'type_orders.name')
            ->orderByDesc('total')
            ->get();

        // 3. Desglose por método de pago, agrupado por tipo de pedido
        $paymentsByType = DB::table('cash_payments')
            ->join('orders', 'cash_payments.order_id', '=', 'orders.id')
            ->select(
                'orders.type_id',
                'cash_payments.payment_method',
                DB::raw('SUM(cash_payments.amount) as amount')
            )
            ->where('orders.is_paid', 1)
            ->when($this->location_id, fn($q) => $q->where('orders.location_id', $this->location_id))
            ->when($this->floor_id, fn($q) => $q->where('orders.floor_id', $this->floor_id))
            ->whereBetween('orders.created_at', $this->getDateRange())
            ->groupBy('orders.type_id', 'cash_payments.payment_method')
            ->get()
            ->groupBy('type_id');

        // 4. Costo de lo vendido por tipo de pedido (para calcular utilidad),
        // excluyendo empaques/aseo
        $costsByType = DB::table('inventory_movements as im')
            ->join('order_details as od', function ($join) {
                $join->on('od.id', '=', 'im.reference_id')
                    ->where('im.reference_type', '=', \App\Models\OrderDetail::class);
            })
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->join('inventory_items as ii', 'ii.id', '=', 'im.inventory_item_id')
            ->whereIn('im.type', ['sale_out', 'sale_reversal_in'])
            ->whereNotIn('ii.type', ['packaging', 'cleaning'])
            ->where('o.is_paid', 1)
            ->when($this->location_id, fn($q) => $q->where('o.location_id', $this->location_id))
            ->when($this->floor_id, fn($q) => $q->where('o.floor_id', $this->floor_id))
            ->whereBetween('o.created_at', $this->getDateRange())
            ->select('o.type_id', DB::raw('SUM(-im.quantity * im.unit_cost) as cost'))
            ->groupBy('o.type_id')
            ->pluck('cost', 'type_id');

        // 5. Combinar
        $this->salesByType = $types->map(function ($type) use ($paymentsByType, $costsByType) {

            $methodTotals = [];
            foreach ($this->paymentMethods as $method) {
                $methodTotals[$method] = 0;
            }

            if (isset($paymentsByType[$type->type_id])) {
                foreach ($paymentsByType[$type->type_id] as $payment) {
                    $methodTotals[$payment->payment_method] =
                        ($methodTotals[$payment->payment_method] ?? 0) + $payment->amount;
                }
            }

            $type->payments = $methodTotals;
            $type->cost = (float) ($costsByType[$type->type_id] ?? 0);
            $type->utility = (float) $type->total - $type->cost;

            return $type;
        });
    }

    public function exportExcel()
    {
        return Excel::download(
            new OrderTypeSalesExport(
                $this->location_id,
                $this->floor_id,
                $this->date_from,
                $this->date_to
            ),
            'rentabilidad-por-tipo-pedido-' . now()->format('Y-m-d') . '.xlsx'
        );
    }

    public function render()
    {
        return view('livewire.restaurant-reports.order-type-report');
    }
}
