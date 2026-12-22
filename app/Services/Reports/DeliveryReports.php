<?php

namespace App\Services\Reports;

use App\Models\Order;
use App\Models\OrderDetail;
use App\Services\Picadas\PicadaComposer;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reportes de domicilios (punto 3). Un domicilio es un pedido sin mesa
 * (orders.table_id NULL); las ventas cuentan sólo los entregados. Los medios
 * de pago salen de order_delivery_payments (un pedido puede tener varios).
 */
class DeliveryReports
{
    const DELIVERED = Order::STATUS_DELIVERED;

    public function __construct(private ?Carbon $from = null, private ?Carbon $to = null) {}

    /*
    |--------------------------------------------------------------------------
    | Pedidos de domicilio con su detalle y las modificaciones de picadas
    |--------------------------------------------------------------------------
    */

    public function orders(?int $limit = null): array
    {
        $base = $this->dated(DB::table('orders as o'))->whereNull('o.table_id');

        $summary = (clone $base)->selectRaw('COUNT(*) as orders,
                SUM(o.status_id = ?) as delivered,
                SUM(CASE WHEN o.status_id = ? THEN o.total ELSE 0 END) as total', [self::DELIVERED, self::DELIVERED])
            ->first();

        $modified = (clone $base)->join('order_details as od', 'od.order_id', '=', 'o.id')
            ->where('o.status_id', self::DELIVERED)
            ->whereNotNull('od.base_price')
            ->sum('od.quantity');

        $orders = $base
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')
            ->leftJoin('users as u', 'u.id', '=', 'o.delivery_user_id')
            ->leftJoin('status_orders as s', 's.id', '=', 'o.status_id')
            ->leftJoin('type_orders as t', 't.id', '=', 'o.type_id')
            ->select(
                'o.id', 'o.status_id', 'o.total', 'o.delivery_cost', 'o.packaging_total', 'o.payment_method',
                DB::raw('COALESCE(o.ordered_at, o.created_at) as date'),
                'c.name as customer', 'c.telephone as phone',
                'u.name as delivery', 's.name as status', 't.name as type'
            )
            ->orderByDesc('date')
            ->orderByDesc('o.id')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get();

        $ids = $orders->pluck('id');
        $payments = $this->paymentsByOrder($ids);
        $lines = collect();
        $changes = [];

        // Por lotes: con todo el histórico son decenas de miles de líneas
        foreach ($ids->chunk(2000) as $chunk) {
            $lines = $lines->concat(DB::table('order_details')
                ->whereIn('order_id', $chunk)
                ->orderBy('id')
                ->get(['id', 'order_id', 'product_name', 'quantity', 'price', 'base_price', 'subtotal']));

            // Las modificaciones sólo se calculan para las picadas armadas
            OrderDetail::with('components.unit')
                ->whereIn('order_id', $chunk)
                ->whereNotNull('base_price')
                ->get()
                ->each(function ($d) use (&$changes) {
                    $changes[$d->id] = $d->modification_lines;
                });
        }

        $lines = $lines->groupBy('order_id');

        $rows = $orders->map(fn ($o) => [
            'id' => $o->id,
            'date' => Carbon::parse($o->date)->format('d/m/Y H:i'),
            'customer' => $o->customer ?? 'Sin cliente',
            'phone' => $o->phone,
            'type' => $o->type,
            'status' => $o->status,
            'delivered' => (int) $o->status_id === self::DELIVERED,
            'delivery' => $o->delivery ?? 'Sin asignar',
            'payments' => $payments[$o->id] ?? [],
            'payment_text' => $this->paymentText($payments[$o->id] ?? [], $o->payment_method),
            'delivery_cost' => (float) $o->delivery_cost,
            'packaging' => (float) $o->packaging_total,
            'total' => (float) $o->total,
            'lines' => ($lines[$o->id] ?? collect())->map(fn ($d) => [
                'product' => $d->product_name,
                'quantity' => (float) $d->quantity,
                'price' => (float) $d->price,
                'base_price' => $d->base_price !== null ? (float) $d->base_price : null,
                'subtotal' => (float) $d->subtotal,
                'modifications' => $changes[$d->id] ?? [],
            ])->values()->all(),
        ])->all();

        return [
            'orders' => (int) $summary->orders,
            'delivered' => (int) $summary->delivered,
            'total' => (float) $summary->total,
            'modified' => (float) $modified,
            'rows' => $rows,
            'truncated' => $limit && $summary->orders > $limit,
        ];
    }

    public function ordersSheets(): array
    {
        $rows = [];

        foreach ($this->orders()['rows'] as $o) {
            $head = [$o['id'], $o['date'], $o['customer'], $o['phone'], $o['type'], $o['status'], $o['delivery'], $o['payment_text']];

            foreach ($o['lines'] ?: [null] as $line) {
                $rows[] = array_merge($head, $line ? [
                    $line['product'],
                    $line['quantity'],
                    $line['base_price'] ?? $line['price'],
                    $line['price'],
                    $line['base_price'] !== null ? 'Sí' : 'No',
                    implode(' | ', $line['modifications']),
                    $line['subtotal'],
                ] : ['', '', '', '', '', '', ''], [$o['delivery_cost'], $o['total']]);
            }
        }

        return ['Pedidos domicilio' => [
            'headings' => ['Pedido', 'Fecha', 'Cliente', 'Teléfono', 'Canal', 'Estado', 'Domiciliario', 'Medios de pago',
                'Producto', 'Cantidad', 'Precio carta', 'Precio cobrado', 'Modificada', 'Modificaciones', 'Subtotal línea',
                'Valor domicilio', 'Total pedido'],
            'rows' => $rows,
        ]];
    }

    /*
    |--------------------------------------------------------------------------
    | Ventas de domicilio por medio de pago
    |--------------------------------------------------------------------------
    */

    public function byPaymentMethod(): array
    {
        $splits = DB::table('order_delivery_payments')
            ->select('order_id', DB::raw('COUNT(*) as n'))
            ->groupBy('order_id');

        $rows = $this->deliveredPayments()
            ->joinSub($splits, 'sp', 'sp.order_id', '=', 'o.id')
            ->select(
                'm.name',
                DB::raw('COUNT(DISTINCT p.order_id) as orders'),
                DB::raw('SUM(sp.n > 1) as split_orders'),
                DB::raw('SUM(p.amount) as total')
            )
            ->groupBy('m.id', 'm.name', 'm.sort_order')
            ->orderBy('m.sort_order')
            ->get();

        $grand = (float) $rows->sum('total');

        return [
            'rows' => $rows->map(fn ($r) => [
                'name' => $r->name,
                'orders' => (int) $r->orders,
                'split_orders' => (int) $r->split_orders,
                'total' => (float) $r->total,
                'percent' => $grand > 0 ? $r->total / $grand * 100 : 0,
            ])->all(),
            'orders' => (int) $this->deliveredOrders()->count(),
            'total' => $grand,
        ];
    }

    public function byPaymentMethodSheets(): array
    {
        $data = $this->byPaymentMethod();

        $rows = collect($data['rows'])->map(fn ($r) => [
            $r['name'], $r['orders'], $r['split_orders'], $r['total'], round($r['percent'], 2),
        ])->all();

        $rows[] = ['TOTAL', $data['orders'], '', $data['total'], 100];

        return ['Por medio de pago' => [
            'headings' => ['Medio de pago', 'Pedidos', 'De ellos con pago dividido', 'Valor recibido', '% del total'],
            'rows' => $rows,
        ]];
    }

    /*
    |--------------------------------------------------------------------------
    | Resumen por día: cantidad, total y desglose por medio de pago
    |--------------------------------------------------------------------------
    */

    public function daily(): array
    {
        $day = DB::raw('DATE(COALESCE(o.ordered_at, o.created_at))');

        $days = $this->deliveredOrders()
            ->select(DB::raw('DATE(COALESCE(o.ordered_at, o.created_at)) as day'),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(o.total) as total'),
                DB::raw('SUM(o.delivery_cost) as delivery_cost'))
            ->groupBy($day)
            ->orderByDesc('day')
            ->get();

        $byMethod = $this->deliveredPayments()
            ->select(DB::raw('DATE(COALESCE(o.ordered_at, o.created_at)) as day'), 'm.id', 'm.name', 'm.sort_order',
                DB::raw('SUM(p.amount) as total'))
            ->groupBy($day, 'm.id', 'm.name', 'm.sort_order')
            ->get();

        $methods = $byMethod->sortBy('sort_order')->pluck('name', 'id')->unique()->all();
        $amounts = $byMethod->groupBy('day')->map(fn ($r) => $r->pluck('total', 'id')->map(fn ($v) => (float) $v));

        $rows = $days->map(fn ($d) => [
            'day' => $d->day,
            'label' => Carbon::parse($d->day)->locale('es')->translatedFormat('D d/m/Y'),
            'orders' => (int) $d->orders,
            'delivery_cost' => (float) $d->delivery_cost,
            'total' => (float) $d->total,
            'methods' => collect($methods)->map(fn ($n, $id) => $amounts[$d->day][$id] ?? 0)->all(),
        ])->all();

        return [
            'methods' => $methods,
            'rows' => $rows,
            'totals' => [
                'orders' => collect($rows)->sum('orders'),
                'delivery_cost' => collect($rows)->sum('delivery_cost'),
                'total' => collect($rows)->sum('total'),
                'methods' => collect($methods)->map(fn ($n, $id) => collect($rows)->sum(fn ($r) => $r['methods'][$id]))->all(),
            ],
        ];
    }

    public function dailySheets(): array
    {
        $data = $this->daily();
        $rows = [];

        foreach ($data['rows'] as $r) {
            $rows[] = array_merge([$r['label'], $r['orders']], array_values($r['methods']), [$r['delivery_cost'], $r['total']]);
        }

        $rows[] = array_merge(['TOTAL', $data['totals']['orders']], array_values($data['totals']['methods']),
            [$data['totals']['delivery_cost'], $data['totals']['total']]);

        return ['Resumen diario' => [
            'headings' => array_merge(['Día', 'Pedidos entregados'], array_values($data['methods']), ['Valor domicilios', 'Total vendido']),
            'rows' => $rows,
        ]];
    }

    /*
    |--------------------------------------------------------------------------
    | Cierre del día de domicilios (para imprimir en la térmica)
    |--------------------------------------------------------------------------
    */

    public function dayClose(): array
    {
        $all = $this->dated(DB::table('orders as o'))->whereNull('o.table_id');

        $delivered = $this->deliveredOrders()
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(o.total), 0) as total,
                COALESCE(SUM(o.delivery_cost), 0) as delivery_cost, COALESCE(SUM(o.packaging_total), 0) as packaging')
            ->first();

        // Por domiciliario: lo entregado y cuánto de eso fue en efectivo (lo
        // que debe traer a caja)
        $cash = DB::table('order_delivery_payments as p')
            ->join('delivery_payment_methods as m', 'm.id', '=', 'p.delivery_payment_method_id')
            ->where('m.name', 'like', 'Efectivo%')
            ->select('p.order_id', DB::raw('SUM(p.amount) as cash'))
            ->groupBy('p.order_id');

        $byDriver = $this->deliveredOrders()
            ->leftJoin('users as u', 'u.id', '=', 'o.delivery_user_id')
            ->leftJoinSub($cash, 'c', 'c.order_id', '=', 'o.id')
            ->select(DB::raw("COALESCE(u.name, 'Sin asignar') as name"),
                DB::raw('COUNT(*) as orders'),
                DB::raw('SUM(o.total) as total'),
                DB::raw('COALESCE(SUM(c.cash), 0) as cash'))
            ->groupBy('name')
            ->orderByDesc('total')
            ->get();

        // Lo que no quedó entregado: cancelados y los que siguen abiertos
        $others = (clone $all)
            ->leftJoin('status_orders as s', 's.id', '=', 'o.status_id')
            ->where('o.status_id', '<>', self::DELIVERED)
            ->select('o.id', 'o.status_id', 's.name as status', 'o.total',
                DB::raw('COALESCE(o.ordered_at, o.created_at) as date'))
            ->orderBy('date')
            ->get();

        $cancelled = $others->where('status_id', Order::STATUS_CANCELLED);
        $open = $others->whereNotIn('status_id', [Order::STATUS_CANCELLED, Order::STATUS_MERGED]);

        $orders = $this->deliveredOrders()
            ->select('o.id', 'o.total', DB::raw('COALESCE(o.ordered_at, o.created_at) as date'))
            ->orderBy('date')
            ->get();

        $payments = $this->paymentsByOrder($orders->pluck('id'));

        return [
            'orders' => (int) $delivered->orders,
            'total' => (float) $delivered->total,
            'delivery_cost' => (float) $delivered->delivery_cost,
            'packaging' => (float) $delivered->packaging,
            'methods' => $this->byPaymentMethod()['rows'],
            'drivers' => $byDriver->map(fn ($d) => [
                'name' => $d->name, 'orders' => (int) $d->orders, 'total' => (float) $d->total, 'cash' => (float) $d->cash,
            ])->all(),
            'cancelled' => ['orders' => $cancelled->count(), 'total' => (float) $cancelled->sum('total')],
            'open' => $open->map(fn ($o) => [
                'id' => $o->id, 'status' => $o->status, 'total' => (float) $o->total,
                'time' => Carbon::parse($o->date)->format('h:i a'),
            ])->values()->all(),
            'list' => $orders->map(fn ($o) => [
                'id' => $o->id,
                'time' => Carbon::parse($o->date)->format('h:i a'),
                'payment' => collect($payments[$o->id] ?? [])->pluck('name')->implode('+'),
                'total' => (float) $o->total,
            ])->all(),
            'split' => collect($payments)->filter(fn ($p) => count($p) > 1)->count(),
            'modified' => (float) $this->deliveredOrders()
                ->join('order_details as od', 'od.order_id', '=', 'o.id')
                ->whereNotNull('od.base_price')
                ->sum('od.quantity'),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Picadas modificadas: qué se cambió, por qué y cuántas veces
    |--------------------------------------------------------------------------
    */

    /** $channel: delivery (domicilios), tables (mesas) o all. */
    public function modifiedPicadas(string $channel = 'delivery'): array
    {
        $details = $this->channel($this->dated(DB::table('order_details as od')
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->join('products as p', 'p.id', '=', 'od.product_id'))
            ->where('o.status_id', self::DELIVERED)
            ->where('p.is_picada', true), $channel);

        $summary = (clone $details)
            ->select('p.id', 'p.name',
                DB::raw('SUM(od.quantity) as sold'),
                DB::raw('SUM(CASE WHEN od.base_price IS NOT NULL THEN od.quantity ELSE 0 END) as modified'),
                DB::raw('SUM(CASE WHEN od.base_price IS NOT NULL THEN (od.price - od.base_price) * od.quantity ELSE 0 END) as adjustment'))
            ->groupBy('p.id', 'p.name')
            ->havingRaw('SUM(CASE WHEN od.base_price IS NOT NULL THEN od.quantity ELSE 0 END) > 0')
            ->orderByDesc('modified')
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name,
                'sold' => (float) $r->sold,
                'modified' => (float) $r->modified,
                'percent' => $r->sold > 0 ? $r->modified / $r->sold * 100 : 0,
                'adjustment' => (float) $r->adjustment,
            ]);

        $modifiedIds = (clone $details)->whereNotNull('od.base_price')->pluck('od.id');

        $changes = [];

        OrderDetail::with('components')
            ->whereIn('id', $modifiedIds)
            ->chunkById(500, function ($chunk) use (&$changes) {
                foreach ($chunk as $detail) {
                    foreach ($this->changesOf($detail) as [$type, $component, $by, $value, $count]) {
                        $key = implode('|', [$detail->product_name, $type, $component, $by]);

                        $changes[$key] ??= [
                            'picada' => $detail->product_name,
                            'type' => $type,
                            'component' => $component,
                            'by' => $by,
                            'times' => 0,
                            'value' => 0,
                        ];

                        $changes[$key]['times'] += $count * (float) $detail->quantity;
                        $changes[$key]['value'] += $value * (float) $detail->quantity;
                    }
                }
            });

        // Lo más pedido primero
        usort($changes, fn ($a, $b) => [$b['times'], $a['picada']] <=> [$a['times'], $b['picada']]);

        return [
            'summary' => $summary->all(),
            'changes' => $changes,
            'totals' => [
                'sold' => $summary->sum('sold'),
                'modified' => $summary->sum('modified'),
                'adjustment' => $summary->sum('adjustment'),
            ],
        ];
    }

    public function modifiedPicadasSheets(string $channel = 'delivery'): array
    {
        $data = $this->modifiedPicadas($channel);

        return [
            'Cambios' => [
                'headings' => ['Picada', 'Cambio', 'Componente', 'Por', 'Veces', 'Valor (+ cobrado / − descontado)'],
                'rows' => collect($data['changes'])->map(fn ($c) => [
                    $c['picada'], $c['type'], $c['component'], $c['by'], $c['times'], round($c['value']),
                ])->all(),
            ],
            'Por picada' => [
                'headings' => ['Picada', 'Vendidas', 'Modificadas', '% modificadas', 'Ajuste de precio'],
                'rows' => collect($data['summary'])->map(fn ($s) => [
                    $s['name'], $s['sold'], $s['modified'], round($s['percent'], 1), $s['adjustment'],
                ])->all(),
            ],
        ];
    }

    /**
     * Cambios de una línea modificada: [tipo, componente, por, valor en pesos,
     * veces]. Mismo criterio que la descripción corta de la factura. Si la picada
     * trae varias porciones (2 longanizas), cada una que se cambia cuenta.
     */
    private function changesOf(OrderDetail $detail): array
    {
        $components = $detail->components;
        $byItem = $components->keyBy('inventory_item_id');
        $groups = $byItem->map(fn ($c) => $c->swapGroups())->all();
        $result = [];

        foreach ($components as $c) {
            foreach ($groups[$c->inventory_item_id] as $group) {
                $target = $group['to'] ? $byItem->get($group['to']) : null;

                // Valor del cambio: lo que vale el reemplazo menos lo que se quitó
                $removed = $group['quantity'] * (float) $c->unit_value;

                $result[] = $target
                    ? ['Cambió', $c->name, $target->name, $group['added'] * (float) $target->unit_value - $removed, $group['count']]
                    : ['Quitó', $c->name, '—', -$removed, $group['count']];
            }
        }

        foreach ($components as $c) {
            $diff = $c->quantity
                - PicadaComposer::received($groups, (int) $c->inventory_item_id)
                + collect($groups[$c->inventory_item_id])->sum('quantity')
                - $c->base_quantity;

            if ($c->quantity <= 0 || abs($diff) <= PicadaComposer::TOLERANCE * 10) {
                continue;
            }

            // El valor del cambio (más o menos de lo que daba la equivalencia)
            $value = $diff * (float) $c->unit_value;

            if ($c->base_quantity <= 0) {
                $result[] = [$diff > 0 ? 'Aumentó reemplazo' : 'Disminuyó reemplazo', $c->name, '—', $value, 1];
            } else {
                $result[] = [$diff > 0 ? 'Aumentó' : 'Disminuyó', $c->name, '—', $value, 1];
            }
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Apoyo
    |--------------------------------------------------------------------------
    */

    private function dated($query, string $alias = 'o')
    {
        $column = DB::raw("COALESCE($alias.ordered_at, $alias.created_at)");

        if ($this->from) {
            $query->where($column, '>=', $this->from);
        }

        if ($this->to) {
            $query->where($column, '<=', $this->to);
        }

        return $query;
    }

    private function channel($query, string $channel)
    {
        return match ($channel) {
            'tables' => $query->whereNotNull('o.table_id'),
            'all' => $query,
            default => $query->whereNull('o.table_id'),
        };
    }

    private function deliveredOrders()
    {
        return $this->dated(DB::table('orders as o'))
            ->whereNull('o.table_id')
            ->where('o.status_id', self::DELIVERED);
    }

    private function deliveredPayments()
    {
        return $this->deliveredOrders()
            ->join('order_delivery_payments as p', 'p.order_id', '=', 'o.id')
            ->join('delivery_payment_methods as m', 'm.id', '=', 'p.delivery_payment_method_id');
    }

    private function paymentsByOrder(Collection $ids): array
    {
        if ($ids->isEmpty()) {
            return [];
        }

        return DB::table('order_delivery_payments as p')
            ->join('delivery_payment_methods as m', 'm.id', '=', 'p.delivery_payment_method_id')
            ->whereIn('p.order_id', $ids)
            ->orderByDesc('p.amount')
            ->get(['p.order_id', 'm.name', 'p.amount'])
            ->groupBy('order_id')
            ->map(fn ($rows) => $rows->map(fn ($r) => ['name' => $r->name, 'amount' => (float) $r->amount])->all())
            ->all();
    }

    private function paymentText(array $payments, ?string $fallback): string
    {
        if (count($payments) <= 1) {
            return $payments[0]['name'] ?? ($fallback ?: '');
        }

        return collect($payments)
            ->map(fn ($p) => $p['name'] . ' $' . number_format($p['amount'], 0, ',', '.'))
            ->implode(' + ');
    }
}
