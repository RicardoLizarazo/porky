<?php
// app/Exports/OrderTypeSalesExport.php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class OrderTypeSalesExport implements FromCollection, WithHeadings, WithStyles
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

        $types = DB::table('orders')
            ->leftJoin('type_orders', 'orders.type_id', '=', 'type_orders.id')
            ->select(
                'type_orders.id as type_id',
                'type_orders.name as type_name',
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('SUM(orders.total) as total')
            )
            ->where('orders.is_paid', 1)
            ->when($this->locationId, fn($q) => $q->where('orders.location_id', $this->locationId))
            ->when($this->floorId, fn($q) => $q->where('orders.floor_id', $this->floorId))
            ->whereBetween('orders.created_at', $range)
            ->groupBy('type_orders.id', 'type_orders.name')
            ->orderByDesc('total')
            ->get();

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
            ->when($this->locationId, fn($q) => $q->where('o.location_id', $this->locationId))
            ->when($this->floorId, fn($q) => $q->where('o.floor_id', $this->floorId))
            ->whereBetween('o.created_at', $range)
            ->select('o.type_id', DB::raw('SUM(-im.quantity * im.unit_cost) as cost'))
            ->groupBy('o.type_id')
            ->pluck('cost', 'type_id');

        return $types->map(function ($type) use ($costsByType) {
            $cost = (float) ($costsByType[$type->type_id] ?? 0);

            return [
                'Tipo de pedido' => $type->type_name,
                'Pedidos' => $type->orders_count,
                'Total' => $type->total,
                'Costo' => $cost,
                'Utilidad' => (float) $type->total - $cost,
            ];
        });
    }

    public function headings(): array
    {
        return ['Tipo de pedido', 'Pedidos', 'Total', 'Costo', 'Utilidad'];
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
