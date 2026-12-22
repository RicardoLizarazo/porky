<?php
// app/Exports/CashClosingExport.php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CashClosingExport implements FromCollection, WithHeadings, WithStyles
{
    /**
     * @param  array       $methods  Métodos de pago (columnas dinámicas)
     * @param  Collection  $rows     Filas generadas por CashClosingReport::buildRows()
     */
    public function __construct(
        protected array $methods,
        protected Collection $rows,
    ) {}

    public function collection()
    {
        return $this->rows->map(function ($row) {

            $line = [
                $row['id'],
                $row['cash_register'],
                $row['floor'],
                $row['cashier'],
                $row['opened_at'],
                $row['closed_at'] ?? 'Abierta',
                $row['opening_amount'],
            ];

            foreach ($this->methods as $method) {
                $line[] = $row['payments'][$method] ?? 0;
            }

            return array_merge($line, [
                $row['sales_total'],
                $row['orders_count'],
                $row['expected_cash'],
                $row['counted_cash'] ?? '',
                $row['difference'] ?? '',
                $row['closed_by'] ?? '',
                $row['closing_notes'] ?? '',
            ]);
        });
    }

    public function headings(): array
    {
        return array_merge(
            ['#', 'Caja', 'Piso', 'Cajero', 'Apertura', 'Cierre', 'Base'],
            $this->methods,
            ['Total Ventas', 'Pedidos', 'Efectivo Esperado', 'Efectivo Contado', 'Diferencia', 'Cerrado por', 'Observaciones']
        );
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
