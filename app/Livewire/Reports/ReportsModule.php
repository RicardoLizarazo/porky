<?php

namespace App\Livewire\Reports;

use Livewire\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\ProductsReportExport;
use App\Exports\CustomersReportExport;
use App\Exports\DeliveryReportExport;
use App\Exports\ReportSheetsExport;
use App\Services\Reports\DeliveryReports;

class ReportsModule extends Component
{
    public $from;
    public $to;

    public $report = 'products';

    public $data = [];

    // sólo aplica al reporte "products": false = más vendidos (cantidad),
    // true = más rentables (utilidad)
    public $sortByUtility = false;

    // sólo "modified_picadas": delivery (domicilios), tables (mesas) o all
    public $channel = 'delivery';

    const STATUS_DELIVERED = 5;

    // Reportes de domicilio que, sin fechas, muestran el día de hoy
    const TODAY_BY_DEFAULT = ['delivery_orders', 'delivery_daily'];

    // Pedidos que se muestran en pantalla (el Excel los trae todos)
    const SCREEN_LIMIT = 300;

    // El Excel del detalle de pedidos tiene una fila por producto: con más de
    // unos meses el archivo tarda minutos en armarse y agota la memoria
    const ORDERS_EXPORT_MAX_DAYS = 93;

    public function mount($type = 'products')
    {
        $this->report = $type;

        // 🔥 SIN fechas por defecto = histórico completo
        $this->from = null;
        $this->to   = null;

        $this->generate();
    }

    public function updated($field)
    {
        if (in_array($field, ['from', 'to', 'report', 'sortByUtility', 'channel'])) {
            $this->generate();
        }
    }

    // ================= FILTRO GLOBAL DE FECHA =================

    private function applyDateFilter($query, $from, $to, $alias = 'o')
    {
        $column = DB::raw("COALESCE($alias.ordered_at, $alias.created_at)");

        // Histórico completo
        if (!$from && !$to) {
            return $query;
        }

        // Solo desde
        if ($from && !$to) {
            return $query->where($column, '>=', $from);
        }

        // Solo hasta
        if (!$from && $to) {
            return $query->where($column, '<=', $to);
        }

        // Rango completo
        return $query->whereBetween($column, [$from, $to]);
    }

    // ================= GENERADOR =================

    public function generate()
    {
        if (in_array($this->report, self::TODAY_BY_DEFAULT) && !$this->from && !$this->to) {
            $this->from = $this->to = now()->toDateString();
        }

        [$from, $to] = $this->range();

        $this->data = match ($this->report) {
            'products'         => $this->products($from, $to),
            'customers'        => $this->customers($from, $to),
            'delivery'         => $this->delivery($from, $to),
            'delivery_detail'  => $this->deliveryDetail($from, $to),
            'payments'         => $this->reports()->byPaymentMethod(),
            'delivery_orders'  => $this->reports()->orders(self::SCREEN_LIMIT),
            'delivery_daily'   => $this->reports()->daily(),
            'modified_picadas' => $this->reports()->modifiedPicadas($this->channel),
            default            => [],
        };
    }

    private function range(): array
    {
        return [
            $this->from ? Carbon::parse($this->from)->startOfDay() : null,
            $this->to ? Carbon::parse($this->to)->endOfDay() : null,
        ];
    }

    private function reports(): DeliveryReports
    {
        return new DeliveryReports(...$this->range());
    }

    // ================= REPORTES =================

    private function products($from, $to)
    {
        $query = DB::table('order_details as od')
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->join('products as p', 'p.id', '=', 'od.product_id')
            ->select(
                'p.id',
                'p.name',
                DB::raw('SUM(od.quantity) as quantity'),
                DB::raw('SUM(od.subtotal) as total'),
                // 🔥 promedio real ponderado
                DB::raw('SUM(od.subtotal) / NULLIF(SUM(od.quantity), 0) as avg_price'),
                // Picadas armadas a la medida: unidades y lo que cambió el precio
                DB::raw('SUM(CASE WHEN od.base_price IS NOT NULL THEN od.quantity ELSE 0 END) as modified'),
                DB::raw('SUM(CASE WHEN od.base_price IS NOT NULL THEN (od.price - od.base_price) * od.quantity ELSE 0 END) as adjustment')
            )
            ->where('o.status_id', self::STATUS_DELIVERED);

        $this->applyDateFilter($query, $from, $to, 'o');

        $rows = $query->groupBy('p.id', 'p.name')->get();

        $costsByProduct = $this->productCosts($from, $to);

        $rows = $rows->map(function ($row) use ($costsByProduct) {
            $cost = (float) ($costsByProduct[$row->id] ?? 0);

            $row->cost = $cost;
            $row->utility = (float) $row->total - $cost;
            $row->utility_percent = $row->total > 0 ? ($row->utility / (float) $row->total) * 100 : 0;

            return $row;
        });

        return $this->sortByUtility
            ? $rows->sortByDesc('utility')->values()
            : $rows->sortByDesc('quantity')->values();
    }

    /**
     * Costo real de lo vendido por producto, sumando todos los movimientos
     * de venta/reversión referenciados a sus líneas de pedido (cubre tanto
     * productos de reventa como platos con receta de varios ingredientes),
     * excluyendo empaques/aseo para no inflar el costo del plato.
     */
    private function productCosts($from, $to)
    {
        $query = DB::table('inventory_movements as im')
            ->join('order_details as od', function ($join) {
                $join->on('od.id', '=', 'im.reference_id')
                    ->where('im.reference_type', '=', \App\Models\OrderDetail::class);
            })
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->join('inventory_items as ii', 'ii.id', '=', 'im.inventory_item_id')
            ->whereIn('im.type', ['sale_out', 'sale_reversal_in'])
            ->whereNotIn('ii.type', ['packaging', 'cleaning'])
            ->where('o.status_id', self::STATUS_DELIVERED);

        $this->applyDateFilter($query, $from, $to, 'o');

        return $query
            ->select('od.product_id', DB::raw('SUM(-im.quantity * im.unit_cost) as cost'))
            ->groupBy('od.product_id')
            ->pluck('cost', 'product_id');
    }

    private function customers($from, $to)
    {
        $query = DB::table('orders as o')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->select(
                'c.name',
                'c.email',
                DB::raw('COUNT(o.id) as orders'),
                DB::raw('SUM(o.total) as total'),
                DB::raw('AVG(o.total) as avg')
            )
            ->where('o.status_id', self::STATUS_DELIVERED);

        $this->applyDateFilter($query, $from, $to, 'o');

        return $query
            ->groupBy('c.name', 'c.email')
            ->orderByDesc('orders')
            ->get();
    }

    private function delivery($from, $to)
    {
        // Por medio de pago real: un pedido pagado con dos medios suma en ambos
        // con el valor de cada uno
        $query = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.delivery_user_id')
            ->join('order_delivery_payments as p', 'p.order_id', '=', 'o.id')
            ->join('delivery_payment_methods as m', 'm.id', '=', 'p.delivery_payment_method_id')
            ->select(
                DB::raw('COALESCE(u.name, "Sin asignar") as delivery'),
                'm.name as payment_method',
                DB::raw('COUNT(DISTINCT o.id) as orders'),
                DB::raw('SUM(p.amount) as total')
            )
            ->where('o.status_id', self::STATUS_DELIVERED)

            ->whereNotNull('o.delivery_user_id');

        $this->applyDateFilter($query, $from, $to, 'o');

        return $query
            ->groupBy('delivery', 'm.name')
            ->orderBy('delivery')
            ->orderByDesc('total')
            ->get();
    }

    private function deliveryDetail($from, $to)
    {
        $query = DB::table('orders as o')
            ->leftJoin('users as u', 'u.id', '=', 'o.delivery_user_id')
            ->join('customers as c', 'c.id', '=', 'o.customer_id')
            ->select(
                'o.id',
                DB::raw('COALESCE(u.name, "Sin asignar") as delivery'),
                'c.name as customer',
                'o.total',
                'o.payment_method',
                DB::raw('COALESCE(o.ordered_at, o.created_at) as date')
            )
            ->where('o.status_id', self::STATUS_DELIVERED)

            // 🔥 CLAVE: excluir históricos sin domiciliario
            ->whereNotNull('o.delivery_user_id');

        $this->applyDateFilter($query, $from, $to, 'o');

        $orders = $query
            ->orderBy('delivery')
            ->orderByDesc('date')
            ->get();

        return $orders->groupBy('delivery');
    }

    // ================= EXPORT =================

    public function export()
    {
        $this->generate();

        if ($this->report === 'delivery_orders') {
            [$from, $to] = $this->range();

            if (!$from || !$to || $from->diffInDays($to) > self::ORDERS_EXPORT_MAX_DAYS) {
                $this->dispatch('report-error', message: 'El Excel de pedidos de domicilio se descarga por rangos de hasta 3 meses. Ajusta las fechas Desde y Hasta.');
                return null;
            }
        }

        $sheets = match ($this->report) {
            'payments'         => $this->reports()->byPaymentMethodSheets(),
            'delivery_orders'  => $this->reports()->ordersSheets(),
            'delivery_daily'   => $this->reports()->dailySheets(),
            'modified_picadas' => $this->reports()->modifiedPicadasSheets($this->channel),
            'delivery_detail'  => $this->deliveryDetailSheets(),
            default            => null,
        };

        if ($sheets) {
            return Excel::download(new ReportSheetsExport($sheets), $this->fileName(match ($this->report) {
                'payments'         => 'domicilios_medios_pago',
                'delivery_orders'  => 'pedidos_domicilio',
                'delivery_daily'   => 'resumen_diario_domicilios',
                'modified_picadas' => 'picadas_modificadas',
                'delivery_detail'  => 'domiciliario_detallado',
            }));
        }

        return match ($this->report) {

            'products' => Excel::download(
                new ProductsReportExport($this->data),
                $this->fileName('productos')
            ),

            'customers' => Excel::download(
                new CustomersReportExport($this->data),
                $this->fileName('clientes')
            ),

            'delivery' => Excel::download(
                new DeliveryReportExport($this->data),
                $this->fileName('domiciliarios')
            ),

        };
    }

    private function deliveryDetailSheets(): array
    {
        $rows = [];

        foreach ($this->data as $delivery => $orders) {
            foreach ($orders as $order) {
                $order = (object) $order;
                $rows[] = [$delivery, $order->id, Carbon::parse($order->date)->format('d/m/Y H:i'),
                    $order->customer, $order->payment_method, (float) $order->total];
            }
        }

        return ['Domiciliario detallado' => [
            'headings' => ['Domiciliario', 'Pedido', 'Fecha', 'Cliente', 'Medio de pago', 'Total'],
            'rows' => $rows,
        ]];
    }

    private function fileName($prefix)
    {
        $date = now()->format('Ymd_His');
        $random = Str::upper(Str::random(4));

        return "{$prefix}_{$date}_{$random}.xlsx";
    }

    public function render()
    {
        return view('livewire.reports.reports-module');
    }
}