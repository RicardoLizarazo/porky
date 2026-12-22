<?php

namespace App\Http\Controllers;

use App\Models\InventoryItem;
use App\Models\InventoryWeek;
use Barryvdh\DomPDF\Facade\Pdf;

class InventoryWeekController extends Controller
{
    public function countSheet(InventoryWeek $inventoryWeek)
    {
        $items = InventoryItem::active()
            ->with('baseUnit')
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->groupBy('type_label');

        $pdf = Pdf::loadView('inventory.inventory-weeks.count-sheet-pdf', [
            'week' => $inventoryWeek,
            'itemsByType' => $items,
        ])->setPaper('A4');

        return $pdf->stream("planilla-conteo-{$inventoryWeek->start_date->format('Y-m-d')}.pdf");
    }
}
