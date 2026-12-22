<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InventoryTraceabilityExport implements FromCollection, WithHeadings, WithStrictNullComparison, WithStyles
{
    public function __construct(protected $rows) {}

    public function collection()
    {
        return collect($this->rows)->map(fn($row) => [
            $row->name,
            $row->type_label,
            $row->unit,
            $row->opening,
            $row->purchases,
            $row->sales,
            $row->processes,
            $row->outputs,
            $row->adjustments,
            $row->closing,
            $row->stock,
            $row->difference,
            $row->average_cost,
        ]);
    }

    public function headings(): array
    {
        return [
            'Producto', 'Tipo', 'Unidad', 'Saldo inicial', 'Compras', 'Ventas', 'Desposte/Merma/Tandas',
            'Salidas manuales', 'Ajustes', 'Saldo final', 'Stock actual', 'Descuadre', 'Costo promedio',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
