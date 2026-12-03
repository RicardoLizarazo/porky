<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ProductsReportExport implements FromCollection, WithHeadings
{
    protected $data;

    public function __construct($data)
    {
        $this->data = collect($data)->map(function ($row) {
            return [
                'Producto' => $row->name,
                'Cantidad' => $row->quantity,
                'Total' => $row->total,
                'Promedio' => $row->avg_price,
                'Costo' => $row->cost ?? null,
                'Utilidad' => $row->utility ?? null,
                'Utilidad %' => isset($row->utility_percent) ? round($row->utility_percent, 2) : null,
                'Unidades modificadas' => $row->modified ?? 0,
                'Ajuste por modificaciones' => $row->adjustment ?? 0,
            ];
        });
    }

    public function headings(): array
    {
        return ['Producto', 'Cantidad', 'Total', 'Promedio', 'Costo', 'Utilidad', 'Utilidad %',
            'Unidades modificadas', 'Ajuste por modificaciones'];
    }

    public function collection()
    {
        return $this->data;
    }
}
