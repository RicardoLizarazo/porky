<div class="btn-group action-group" role="group">

    {{-- 👁️ VER --}}
    <button
        @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('view-order', { id: {{ $row->id }} })"
        class="btn action-btn action-view"
        title="Ver detalle"
        data-toggle="tooltip"
    >
        <i class="fas fa-eye"></i>
    </button>

    {{-- ✏️ EDITAR --}}
    @if(in_array($row->status_id, [1, 2]))
        <button
            @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('edit-order', { id: {{ $row->id }} })"
            class="btn action-btn action-edit"
            title="Editar pedido"
            data-toggle="tooltip"
        >
            <i class="fas fa-pen"></i>
        </button>
    @endif

    {{-- 🔄 CAMBIAR ESTADO --}}
    <div class="btn-group">
        <button
            class="btn action-btn action-warning dropdown-toggle"
            data-toggle="dropdown"
            title="Cambiar estado"
        >
            <i class="fas fa-sync-alt"></i>
        </button>

        <div class="dropdown-menu shadow-lg">
            @foreach(\App\Models\StatusOrder::all() as $status)
                @php
                    // Un domicilio se marca Entregado eligiendo el medio de pago
                    $closesDelivery = $status->id == \App\Models\Order::STATUS_DELIVERED && is_null($row->table_id);
                @endphp
                <a
                    href="#"
                    class="dropdown-item d-flex justify-content-between"
                    @if($closesDelivery)
                        wire:click.prevent="$dispatch('close-delivery', { id: {{ $row->id }} })"
                    @else
                        wire:click.prevent="$dispatch('change-status', {
                            id: {{ $row->id }},
                            status: {{ $status->id }}
                        })"
                    @endif
                >
                    <span>{{ $status->name }}</span>

                    @if($row->status_id == $status->id)
                        <i class="fas fa-check text-success"></i>
                    @endif
                </a>
            @endforeach
        </div>
    </div>

    {{-- 🚚 DOMICILIARIO --}}

    @php
        static $deliveryUsers;

        if (!$deliveryUsers) {
            $deliveryUsers = \App\Models\User::whereHas('roles', function($query) {
                $query->where('name', 'Domiciliario');
            })->pluck('name', 'id');
        }
    @endphp

    <div class="btn-group">
        <button
            class="btn action-btn {{ $row->delivery_user_id ? 'action-success' : 'action-info' }} dropdown-toggle"
            data-toggle="dropdown"
            title="Asignar domiciliario"
        >
            <i class="fas fa-motorcycle"></i>
        </button>

        <div class="dropdown-menu shadow-lg">

            {{-- Quitar asignación --}}
            <a
                href="#"
                class="dropdown-item text-danger"
                wire:click.prevent="$dispatch('change-delivery', {
                    id: {{ $row->id }},
                    delivery: null
                })"
            >
                ❌ Quitar asignación
            </a>

            <div class="dropdown-divider"></div>

            {{-- Lista --}}
            @foreach($deliveryUsers as $id => $name)
                <a
                    href="#"
                    class="dropdown-item d-flex justify-content-between"
                    wire:click.prevent="$dispatch('change-delivery', {
                        id: {{ $row->id }},
                        delivery: {{ $id }}
                    })"
                >
                    <span>{{ $name }}</span>

                    @if($row->delivery_user_id == $id)
                        <i class="fas fa-check text-success"></i>
                    @endif
                </a>
            @endforeach

        </div>
    </div>

    {{-- 💳 MEDIOS DE PAGO (sólo domicilios; las mesas se cobran en caja) --}}
    @if(is_null($row->table_id))
        <button
            @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('edit-payments', { id: {{ $row->id }} })"
            class="btn action-btn action-payment"
            title="Medios de pago{{ $row->payment_method ? ': ' . $row->payment_method : '' }}"
            data-toggle="tooltip"
        >
            <i class="fas fa-credit-card"></i>
        </button>
    @endif

    {{-- 🧾 TICKET --}}
    <a
        href="{{ route('orders.ticket', $row->id) }}"
        target="_blank"
        class="btn action-btn action-dark"
        title="Imprimir ticket"
    >
        <i class="fas fa-receipt"></i>
    </a>

    {{-- ❌ ELIMINAR --}}
    @if($row->status_id == 1)
        <button
            wire:click="$dispatch('delete', {{ $row->id }})"
            class="btn action-btn action-danger"
            title="Eliminar pedido"
        >
            <i class="fas fa-trash"></i>
        </button>
    @endif

</div>