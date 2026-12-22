<?php
// app/Livewire/RestaurantReports/CashClosingReport.php

namespace App\Livewire\RestaurantReports;

use App\Exports\CashClosingExport;
use App\Livewire\RestaurantReports\Concerns\HasReportFilters;
use App\Models\CashRegister;
use App\Models\CashSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Historial de cierres de caja para el administrador.
 *
 * Permite consultar el resultado de cualquier turno (base, ventas por medio
 * de pago, efectivo esperado, contado y diferencia) aunque el cajero no haya
 * impreso el cierre, y reimprimirlo.
 */
class CashClosingReport extends Component
{
    use HasReportFilters;

    // Filtros propios de este reporte
    public $cash_register_id;
    public $user_id;
    public $status = 'closed'; // closed | open | all

    public $cashRegisters = [];
    public $cashiers = [];

    public $paymentMethods = [];
    public $sessions = [];
    public $totals = [];

    // Detalle (modal)
    public $detail = null;

    public function mount()
    {
        $this->mountFilters();

        $this->loadFilterOptions();

        $this->loadReport();
    }

    /*
    |--------------------------------------------------------------------------
    | FILTROS
    |--------------------------------------------------------------------------
    */

    protected function loadFilterOptions(): void
    {
        $this->cashRegisters = CashRegister::query()
            ->when($this->location_id, fn ($q) => $q->where('location_id', $this->location_id))
            ->when($this->floor_id, fn ($q) => $q->where('floor_id', $this->floor_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $this->cashiers = DB::table('cash_sessions')
            ->join('users', 'users.id', '=', 'cash_sessions.user_id')
            ->select('users.id', 'users.name')
            ->distinct()
            ->orderBy('users.name')
            ->get();
    }

    // Se sobrescriben los del trait para refrescar también la lista de cajas.
    public function updatedLocationId()
    {
        $this->floor_id = null;
        $this->cash_register_id = null;

        $this->floors = \App\Models\Floor::query()
            ->where('location_id', $this->location_id)
            ->orderBy('name')
            ->get();

        $this->loadFilterOptions();
        $this->loadReport();
    }

    public function updatedFloorId()
    {
        $this->cash_register_id = null;

        $this->loadFilterOptions();
        $this->loadReport();
    }

    public function updatedCashRegisterId()
    {
        $this->loadReport();
    }

    public function updatedUserId()
    {
        $this->loadReport();
    }

    public function updatedStatus()
    {
        $this->loadReport();
    }

    /*
    |--------------------------------------------------------------------------
    | REPORTE
    |--------------------------------------------------------------------------
    */

    /**
     * Sesiones de caja que cumplen los filtros. La fecha se toma del cierre;
     * si la caja sigue abierta, de la apertura.
     */
    protected function sessionsQuery()
    {
        return CashSession::query()
            ->with([
                'cashRegister:id,name,location_id,floor_id',
                'cashRegister.floor:id,name',
                'user:id,name',
                'closedBy:id,name',
            ])
            ->when($this->location_id, fn ($q) => $q->whereHas(
                'cashRegister', fn ($r) => $r->where('location_id', $this->location_id)
            ))
            ->when($this->floor_id, fn ($q) => $q->whereHas(
                'cashRegister', fn ($r) => $r->where('floor_id', $this->floor_id)
            ))
            ->when($this->cash_register_id, fn ($q) => $q->where('cash_register_id', $this->cash_register_id))
            ->when($this->user_id, fn ($q) => $q->where('user_id', $this->user_id))
            ->when($this->status === 'closed', fn ($q) => $q->where('is_open', false))
            ->when($this->status === 'open', fn ($q) => $q->where('is_open', true))
            ->whereBetween(DB::raw('COALESCE(closed_at, opened_at)'), $this->getDateRange())
            ->orderByDesc(DB::raw('COALESCE(closed_at, opened_at)'));
    }

    /**
     * Construye las filas del reporte. Se usa también para la exportación.
     *
     * @return array{0: array, 1: Collection}
     */
    public function buildRows(): array
    {
        $sessions = $this->sessionsQuery()->get();

        $ids = $sessions->pluck('id');

        // Pagos por sesión y método (una sola consulta)
        $payments = DB::table('cash_payments')
            ->whereIn('cash_session_id', $ids)
            ->select(
                'cash_session_id',
                'payment_method',
                DB::raw('SUM(amount) as amount')
            )
            ->groupBy('cash_session_id', 'payment_method')
            ->get()
            ->groupBy('cash_session_id');

        // Pedidos pagados por sesión
        $ordersCount = DB::table('orders')
            ->whereIn('cash_session_id', $ids)
            ->where('is_paid', 1)
            ->select('cash_session_id', DB::raw('COUNT(*) as total'))
            ->groupBy('cash_session_id')
            ->pluck('total', 'cash_session_id');

        // Métodos de pago: siempre los del cobro y, además, cualquier otro
        // que aparezca en los datos.
        $methods = collect(\App\Livewire\Cash\CashierOrders::PAYMENT_METHODS)
            ->merge($payments->flatten()->pluck('payment_method'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $rows = $sessions->map(function (CashSession $session) use ($payments, $ordersCount, $methods) {

            $byMethod = array_fill_keys($methods, 0.0);

            foreach ($payments->get($session->id, collect()) as $payment) {
                $byMethod[$payment->payment_method] = (float) $payment->amount;
            }

            $opening = (float) $session->opening_amount;
            $salesTotal = array_sum($byMethod);
            $expectedCash = $opening + ($byMethod['Efectivo'] ?? 0);
            $counted = $session->is_open ? null : (float) $session->closing_amount;
            $difference = $counted === null ? null : $counted - $expectedCash;

            return [
                'id' => $session->id,
                'is_open' => (bool) $session->is_open,
                'cash_register' => $session->cashRegister?->name ?? '-',
                'floor' => $session->cashRegister?->floor?->name ?? '-',
                'cashier' => $session->user?->name ?? '-',
                'closed_by' => $session->closedBy?->name,
                'opened_at' => $session->opened_at?->format('d/m/Y h:i a'),
                'closed_at' => $session->closed_at?->format('d/m/Y h:i a'),
                'opening_amount' => $opening,
                'payments' => $byMethod,
                'sales_total' => $salesTotal,
                'orders_count' => (int) ($ordersCount[$session->id] ?? 0),
                'expected_cash' => $expectedCash,
                'counted_cash' => $counted,
                'difference' => $difference,
                'opening_notes' => $session->opening_notes,
                'closing_notes' => $session->closing_notes,
            ];
        });

        return [$methods, $rows];
    }

    public function loadReport()
    {
        [$methods, $rows] = $this->buildRows();

        $this->paymentMethods = $methods;
        $this->sessions = $rows->all();

        $closed = $rows->where('is_open', false);

        $this->totals = [
            'sessions' => $rows->count(),
            'orders' => $rows->sum('orders_count'),
            'sales' => $rows->sum('sales_total'),
            'payments' => collect($methods)
                ->mapWithKeys(fn ($m) => [$m => $rows->sum(fn ($r) => $r['payments'][$m] ?? 0)])
                ->all(),
            'shortage' => $closed->where('difference', '<', 0)->sum('difference'),
            'surplus' => $closed->where('difference', '>', 0)->sum('difference'),
            'shortage_count' => $closed->where('difference', '<', 0)->count(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | DETALLE
    |--------------------------------------------------------------------------
    */

    public function showDetail($sessionId)
    {
        $this->detail = collect($this->sessions)->firstWhere('id', (int) $sessionId);

        $this->dispatch('open-cash-closing-detail');
    }

    /*
    |--------------------------------------------------------------------------
    | EXPORTAR
    |--------------------------------------------------------------------------
    */

    public function exportExcel()
    {
        [$methods, $rows] = $this->buildRows();

        return Excel::download(
            new CashClosingExport($methods, $rows),
            'cierres-de-caja-' . now()->format('Y-m-d') . '.xlsx'
        );
    }

    public function render()
    {
        return view('livewire.restaurant-reports.cash-closing-report');
    }
}
