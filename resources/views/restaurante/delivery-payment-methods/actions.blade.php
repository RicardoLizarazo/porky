<div class="btn-group" role="group">
    @can('delivery-payment-methods.edit')
        <button
            @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('edit', {id: {{ $method->id }}})"
            class="btn btn-cef btn-cef-edit"
            title="Editar"
            data-toggle="tooltip">
            <i class="fas fa-edit"></i>
        </button>

        <button
            wire:click="$dispatch('toggle-method', {id: {{ $method->id }}})"
            class="btn btn-cef {{ $method->is_active ? 'btn-cef-delete' : 'btn-success' }}"
            title="{{ $method->is_active ? 'Desactivar' : 'Activar' }}"
            data-toggle="tooltip">
            <i class="fas fa-power-off"></i>
        </button>
    @endcan
</div>
