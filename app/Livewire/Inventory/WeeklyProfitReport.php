<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryWeek;
use App\Models\InventoryItem;
use App\Models\InventoryMovement;
use App\Models\InventoryTransformation;
use App\Models\OrderDetail;
use App\Exports\WeeklyProfitReportExport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class WeeklyProfitReport extends Component
{
    public $inventory_week_id;

    public $weeks = [];

    public function mount()
    {
        if (!Auth::user()?->can('weekly_profit_report.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->weeks = InventoryWeek::orderByDesc('start_date')->get();
        $this->inventory_week_id = $this->weeks->first()?->id;
    }

    public function render()
    {
        return view('inventory.weekly-profit-report.index', [
            'week' => $this->currentWeek(),
            'figures' => $this->figures(),
        ]);
    }

    private function currentWeek(): ?InventoryWeek
    {
        return collect($this->weeks)->firstWhere('id', (int) $this->inventory_week_id);
    }

    private function dateRange(): array
    {
        $week = $this->currentWeek();

        if (!$week) {
            return [now()->startOfWeek(), now()->endOfWeek()];
        }

        return [$week->start_date->copy()->startOfDay(), $week->end_date->copy()->endOfDay()];
    }

    private function figures(): array
    {
        [$from, $to] = $this->dateRange();

        $sales = (float) DB::table('orders')
            ->where('is_paid', 1)
            ->whereBetween('created_at', [$from, $to])
            ->sum('total');

        // excluye empaques/aseo: esos ya se reportan en sus propias líneas,
        // para no duplicar su valor dentro de "costo de lo vendido"
        $cogs = $this->movementValue($from, $to, [
            InventoryMovement::TYPE_SALE_OUT,
            InventoryMovement::TYPE_SALE_REVERSAL_IN,
        ], joinOrders: true, excludeItemTypes: [InventoryItem::TYPE_PACKAGING, InventoryItem::TYPE_CLEANING]);

        $wasteFromTransformations = $this->mermaTransformationsValue($from, $to);
        $wasteFromManual = $this->movementValue($from, $to, [InventoryMovement::TYPE_WASTE_OUT]);
        $waste = $wasteFromTransformations + $wasteFromManual;

        $packaging = $this->movementValue($from, $to, [
            InventoryMovement::TYPE_SALE_OUT,
            InventoryMovement::TYPE_SALE_REVERSAL_IN,
        ], itemType: InventoryItem::TYPE_PACKAGING);

        $cleaning = $this->movementValue($from, $to, [
            InventoryMovement::TYPE_SALE_OUT,
            InventoryMovement::TYPE_SALE_REVERSAL_IN,
            InventoryMovement::TYPE_CONSUMPTION_OUT,
        ], itemType: InventoryItem::TYPE_CLEANING);

        $employeeMarket = $this->movementValue($from, $to, [InventoryMovement::TYPE_EMPLOYEE_CONSUMPTION_OUT]);

        $utility = $sales - $cogs - $waste - $packaging - $cleaning - $employeeMarket;

        return [
            'sales' => $sales,
            'cogs' => $cogs,
            'waste' => $waste,
            'packaging' => $packaging,
            'cleaning' => $cleaning,
            'employee_market' => $employeeMarket,
            'utility' => $utility,
        ];
    }

    /**
     * Suma el valor (-quantity*unit_cost) de movimientos de los tipos dados
     * en el rango de fechas. Si $joinOrders, filtra además por la fecha del
     * pedido (no la del movimiento) para que cuadre con "ventas" de esa
     * semana; si $itemType, filtra por tipo de producto de inventario.
     */
    private function movementValue($from, $to, array $types, bool $joinOrders = false, ?string $itemType = null, array $excludeItemTypes = []): float
    {
        $query = DB::table('inventory_movements as im')
            ->whereIn('im.type', $types);

        if ($itemType || !empty($excludeItemTypes)) {
            $query->join('inventory_items as ii', 'ii.id', '=', 'im.inventory_item_id');

            if ($itemType) {
                $query->where('ii.type', $itemType);
            }

            if (!empty($excludeItemTypes)) {
                $query->whereNotIn('ii.type', $excludeItemTypes);
            }
        }

        if ($joinOrders) {
            $query->join('order_details as od', function ($join) {
                $join->on('od.id', '=', 'im.reference_id')
                    ->where('im.reference_type', '=', OrderDetail::class);
            })
                ->join('orders as o', 'o.id', '=', 'od.order_id')
                ->where('o.is_paid', 1)
                ->whereBetween('o.created_at', [$from, $to]);
        } else {
            $query->whereBetween('im.created_at', [$from, $to]);
        }

        return (float) $query->sum(DB::raw('-im.quantity * im.unit_cost'));
    }

    private function mermaTransformationsValue($from, $to): float
    {
        $transformations = InventoryTransformation::with('details')
            ->where('type', InventoryTransformation::TYPE_MERMA)
            ->whereBetween('event_date', [$from, $to])
            ->get();

        return (float) $transformations->sum(function (InventoryTransformation $t) {
            $outputQty = $t->details->sum('quantity');

            return max(0, (float) $t->source_quantity - $outputQty) * (float) $t->source_unit_cost;
        });
    }

    public function exportExcel()
    {
        $week = $this->currentWeek();

        return Excel::download(
            new WeeklyProfitReportExport($week, $this->figures()),
            'informe-semanal-' . ($week?->start_date->format('Y-m-d') ?? now()->format('Y-m-d')) . '.xlsx'
        );
    }
}
