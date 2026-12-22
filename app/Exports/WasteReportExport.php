<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WasteReportExport implements FromCollection, WithHeadings, WithStyles
{
    public function __construct(protected $rows) {}

    public function collection()
    {
        return collect($this->rows)->map(fn($row) => [
            'Fecha' => \Illuminate\Support\Carbon::parse($row->date)->format('d/m/Y'),
            'Producto' => $row->product,
            'Origen' => $row->source,
            'Cantidad perdida' => $row->quantity,
            'Valor perdido' => $row->value,
            '% sobre lo comprado' => $row->percent !== null ? round($row->percent, 2) . '%' : '-',
        ]);
    }

    public function headings(): array
    {
        return ['Fecha', 'Producto', 'Origen', 'Cantidad perdida', 'Valor perdido', '% sobre lo comprado'];
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
