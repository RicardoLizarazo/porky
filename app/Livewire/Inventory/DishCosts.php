<?php

namespace App\Livewire\Inventory;

use Livewire\Component;
use Illuminate\Support\Facades\Auth;

class DishCosts extends Component
{
    public function mount()
    {
        if (!Auth::user()?->can('dish_costs.view')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }
    }

    public function render()
    {
        return view('inventory.dish-costs.index');
    }
}
