<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel de una o varias hojas a partir de arreglos:
 * ['Título hoja' => ['headings' => [...], 'rows' => [[...], ...]], ...]
 */
class ReportSheetsExport implements WithMultipleSheets
{
    public function __construct(protected array $sheets) {}

    public function sheets(): array
    {
        $sheets = [];

        foreach ($this->sheets as $title => $sheet) {
            $sheets[] = new class($title, $sheet['headings'], $sheet['rows']) implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles {
                public function __construct(private string $title, private array $headings, private array $rows) {}

                public function array(): array
                {
                    return $this->rows;
                }

                public function headings(): array
                {
                    return $this->headings;
                }

                public function title(): string
                {
                    // Excel: máximo 31 caracteres y sin : \ / ? * [ ]
                    return mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], '', $this->title), 0, 31);
                }

                public function styles(Worksheet $sheet)
                {
                    return [1 => ['font' => ['bold' => true]]];
                }
            };
        }

        return $sheets;
    }
}
