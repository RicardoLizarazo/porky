<?php

namespace App\Exports;

use App\Models\InventoryWeek;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WeeklyProfitReportExport implements FromCollection, WithHeadings, WithStyles
{
    public function __construct(
        protected ?InventoryWeek $week,
        protected array $figures,
    ) {}

    public function collection()
    {
        return collect([
            ['Ventas', $this->figures['sales']],
            ['Costo de lo vendido', $this->figures['cogs']],
            ['Merma', $this->figures['waste']],
            ['Empaques', $this->figures['packaging']],
            ['Aseo', $this->figures['cleaning']],
            ['Mercado de empleados', $this->figures['employee_market']],
            ['Utilidad', $this->figures['utility']],
        ]);
    }

    public function headings(): array
    {
        $range = $this->week
            ? $this->week->start_date->format('d/m/Y') . ' - ' . $this->week->end_date->format('d/m/Y')
            : '';

        return ["Concepto (semana {$range})", 'Valor'];
    }

    public function styles(Worksheet $sheet)
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
