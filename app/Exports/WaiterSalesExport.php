<?php
// app/Exports/WaiterSalesExport.php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WaiterSalesExport implements FromCollection, WithHeadings, WithStyles
{
    public function __construct(
        protected ?int $locationId,
        protected ?int $floorId,
        protected string $dateFrom,
        protected string $dateTo,
    ) {}

    public function collection()
    {
        $range = [$this->dateFrom . ' 00:00:00', $this->dateTo . ' 23:59:59'];

        $waiters = DB::table('orders')
            ->leftJoin('users', 'orders.user_id', '=', 'users.id')
            ->select(
                'users.id as user_id',
                'users.name as user_name',
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('SUM(orders.total) as total')
            )
            ->where('orders.is_paid', 1)
            ->when($this->locationId, fn($q) => $q->where('orders.location_id', $this->locationId))
            ->when($this->floorId, fn($q) => $q->where('orders.floor_id', $this->floorId))
            ->whereBetween('orders.created_at', $range)
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total')
            ->get();

        $costsByWaiter = DB::table('inventory_movements as im')
            ->join('order_details as od', function ($join) {
                $join->on('od.id', '=', 'im.reference_id')
                    ->where('im.reference_type', '=', \App\Models\OrderDetail::class);
            })
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->join('inventory_items as ii', 'ii.id', '=', 'im.inventory_item_id')
            ->whereIn('im.type', ['sale_out', 'sale_reversal_in'])
            ->whereNotIn('ii.type', ['packaging', 'cleaning'])
            ->where('o.is_paid', 1)
            ->when($this->locationId, fn($q) => $q->where('o.location_id', $this->locationId))
            ->when($this->floorId, fn($q) => $q->where('o.floor_id', $this->floorId))
            ->whereBetween('o.created_at', $range)
            ->select('o.user_id', DB::raw('SUM(-im.quantity * im.unit_cost) as cost'))
            ->groupBy('o.user_id')
            ->pluck('cost', 'user_id');

        return $waiters->map(function ($waiter) use ($costsByWaiter) {
            $cost = (float) ($costsByWaiter[$waiter->user_id] ?? 0);

            return [
                'Mesero' => $waiter->user_name,
                'Pedidos' => $waiter->orders_count,
                'Total' => $waiter->total,
                'Costo' => $cost,
                'Utilidad' => (float) $waiter->total - $cost,
            ];
        });
    }

    public function headings(): array
    {
        return ['Mesero', 'Pedidos', 'Total', 'Costo', 'Utilidad'];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
