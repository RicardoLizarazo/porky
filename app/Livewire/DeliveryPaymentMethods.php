<?php

namespace App\Livewire;

use App\Models\DeliveryPaymentMethod;
use App\Services\Delivery\DeliveryPayments;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Medios de pago para cerrar los pedidos de domicilio.
 */
class DeliveryPaymentMethods extends Component
{
    #[Locked]
    public $method_id;

    public $name;

    public $sort_order = 0;

    public $is_active = true;

    public function mount()
    {
        abort_unless(Auth::user()?->can('delivery-payment-methods.view'), 403, 'No tienes permiso para acceder a esta sección.');
    }

    public function render()
    {
        return view('restaurante.delivery-payment-methods.index');
    }

    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'min:2',
                'max:60',
                Rule::unique('delivery_payment_methods', 'name')->ignore($this->method_id),
            ],
            'sort_order' => 'required|integer|min:0|max:999',
            'is_active' => 'boolean',
        ];
    }

    protected function validationAttributes(): array
    {
        return ['name' => 'nombre', 'sort_order' => 'orden'];
    }

    public function resetInput()
    {
        $this->reset(['method_id', 'name', 'sort_order', 'is_active']);
        $this->sort_order = (int) DeliveryPaymentMethod::max('sort_order') + 1;
        $this->resetValidation();
    }

    #[On('create')]
    public function create()
    {
        $this->authorizeAction('create');
        $this->resetInput();

        $this->dispatch('open-create-modal');
    }

    public function store()
    {
        $this->authorizeAction('create');
        $this->name = trim((string) $this->name);
        $this->validate();

        DeliveryPaymentMethod::create([
            'name' => $this->name,
            'sort_order' => (int) $this->sort_order,
            'is_active' => (bool) $this->is_active,
        ]);

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    #[On('edit')]
    public function edit($id)
    {
        $this->authorizeAction('edit');
        $this->resetValidation();

        $method = DeliveryPaymentMethod::findOrFail($id);

        $this->method_id = $method->id;
        $this->name = $method->name;
        $this->sort_order = $method->sort_order;
        $this->is_active = $method->is_active;

        $this->dispatch('open-edit-modal');
    }

    public function update()
    {
        $this->authorizeAction('edit');
        $this->name = trim((string) $this->name);
        $this->validate();

        $method = DeliveryPaymentMethod::findOrFail($this->method_id);

        DB::transaction(function () use ($method) {
            $method->update([
                'name' => $this->name,
                'sort_order' => (int) $this->sort_order,
                'is_active' => (bool) $this->is_active,
            ]);

            // Los pedidos guardan también el resumen con el nombre: se actualiza
            if ($method->wasChanged('name')) {
                (new DeliveryPayments())->refreshSummariesFor($method);
            }
        });

        $this->dispatch('update');
        $this->dispatch('refreshDatatable');
    }

    #[On('toggle-method')]
    public function toggle($id)
    {
        $this->authorizeAction('edit');

        $method = DeliveryPaymentMethod::findOrFail($id);

        if ($method->is_active && DeliveryPaymentMethod::active()->count() === 1) {
            $this->dispatch('method-error', message: 'Debe quedar al menos un medio de pago activo.');
            return;
        }

        $method->update(['is_active' => !$method->is_active]);

        $this->dispatch('refreshDatatable');
    }

    private function authorizeAction(string $action): void
    {
        abort_unless(Auth::user()?->can("delivery-payment-methods.$action"), 403);
    }
}
