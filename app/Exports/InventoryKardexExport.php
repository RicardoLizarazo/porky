<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InventoryKardexExport implements FromCollection, WithHeadings, WithStrictNullComparison, WithStyles
{
    public function __construct(protected $movements, protected string $unit) {}

    public function collection()
    {
        return collect($this->movements)->map(fn($movement) => [
            $movement->created_at->format('d/m/Y H:i'),
            $movement->type_label,
            $movement->document,
            $movement->description,
            $movement->quantity,
            $this->unit,
            $movement->unit_cost,
            $movement->balance_after,
            $movement->createdBy->name ?? '-',
            $movement->warning,
        ]);
    }

    public function headings(): array
    {
        return ['Fecha', 'Movimiento', 'Documento', 'Detalle', 'Cantidad', 'Unidad', 'Costo unitario', 'Saldo', 'Registrado por', 'Alerta'];
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
