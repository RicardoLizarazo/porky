<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryTransformation;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class MermasTable extends DataTableComponent
{
    protected $model = InventoryTransformation::class;

    protected $listeners = ['refreshDatatable' => '$refresh'];

    /** memoiza el % de merma histórico promedio por producto, para no repetir la consulta por fila */
    private array $historicalAverageCache = [];

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setDefaultSort('id', 'desc')
            ->setPerPage(25);
    }

    public function columns(): array
    {
        return [
            Column::make("Fecha", "event_date")
                ->sortable()
                ->format(fn($value) => $value->format('d/m/Y')),

            Column::make("Producto")
                ->label(fn($row) => e($row->sourceItem->name ?? '-')),

            Column::make("Procesado")
                ->label(fn($row) => number_format($row->source_quantity, 2) . ' ' . ($row->sourceItem->baseUnit->abbreviation ?? '')),

            Column::make("Aprovechado")
                ->label(fn($row) => number_format($row->details->first()->quantity ?? 0, 2)),

            Column::make("% Merma")
                ->label(fn($row) => $this->wastePercentBadge($row))
                ->html(),

            Column::make("Costo recuperado")
                ->label(fn($row) => '$' . number_format($row->details->first()->unit_cost ?? 0, 2)),

            Column::make("Motivo", "reason")
                ->format(fn($value, $row) => e(InventoryTransformation::$reasons[$value] ?? $value)),

            Column::make("Notas", "notes"),

            Column::make("Estado")
                ->label(fn($row) => $row->status === 'voided'
                    ? '<span class="badge badge-secondary">Anulada</span>'
                    : '<span class="badge badge-success">Confirmada</span>')
                ->html(),

            Column::make("Acciones", "id")
                ->format(fn($value, $row) =>
                    view('inventory.transformations._actions', ['transformation' => $row, 'permissionPrefix' => 'mermas'])
                )->html(),
        ];
    }

    private function wastePercentBadge(InventoryTransformation $row): string
    {
        $outputQty = (float) ($row->details->first()->quantity ?? 0);
        $wastePct = $row->source_quantity > 0
            ? (($row->source_quantity - $outputQty) / $row->source_quantity) * 100
            : 0;

        $historicalAvg = $this->historicalAveragePercent($row->source_inventory_item_id, $row->id);

        $badgeClass = 'badge-secondary';

        if ($historicalAvg !== null && $wastePct > $historicalAvg * 1.5 && $historicalAvg > 0) {
            $badgeClass = 'badge-danger';
        }

        $html = '<span class="badge ' . $badgeClass . '">' . number_format($wastePct, 1) . '%</span>';

        if ($badgeClass === 'badge-danger') {
            $html .= ' <small class="text-danger">⚠ por encima de lo habitual (' . number_format($historicalAvg, 1) . '%)</small>';
        }

        return $html;
    }

    private function historicalAveragePercent(int $sourceItemId, int $excludeId): ?float
    {
        if (array_key_exists($sourceItemId, $this->historicalAverageCache)) {
            return $this->historicalAverageCache[$sourceItemId];
        }

        $rows = InventoryTransformation::query()
            ->where('type', InventoryTransformation::TYPE_MERMA)
            ->where('source_inventory_item_id', $sourceItemId)
            ->where('id', '!=', $excludeId)
            ->with('details')
            ->get();

        if ($rows->isEmpty()) {
            return $this->historicalAverageCache[$sourceItemId] = null;
        }

        $avg = $rows->avg(function ($r) {
            $outputQty = (float) ($r->details->first()->quantity ?? 0);

            return $r->source_quantity > 0
                ? (($r->source_quantity - $outputQty) / $r->source_quantity) * 100
                : 0;
        });

        return $this->historicalAverageCache[$sourceItemId] = $avg;
    }

    public function builder(): Builder
    {
        return InventoryTransformation::query()
            ->select('inventory_transformations.*')
            ->where('type', InventoryTransformation::TYPE_MERMA)
            ->with('sourceItem.baseUnit', 'details.outputItem');
    }
}
