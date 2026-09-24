<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use App\Models\InventoryWeek;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class InventoryWeeks extends Component
{
    public function mount()
    {
        if (!Auth::user()?->can('inventory_weeks.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        $this->ensureCurrentWeekExists();
    }

    public function render()
    {
        return view('inventory.inventory-weeks.index');
    }

    /**
     * Si no existe una semana (lunes-domingo) que cubra la fecha de hoy, se
     * crea sola — no requiere que el usuario "abra" la semana a mano.
     */
    private function ensureCurrentWeekExists(): void
    {
        $today = Carbon::today();
        $start = $today->copy()->startOfWeek(Carbon::MONDAY);
        $end = $today->copy()->endOfWeek(Carbon::SUNDAY);

        InventoryWeek::firstOrCreate(
            ['start_date' => $start->format('Y-m-d')],
            ['end_date' => $end->format('Y-m-d'), 'status' => InventoryWeek::STATUS_OPEN]
        );
    }
}
