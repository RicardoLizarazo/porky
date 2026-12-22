<div class="btn-group" role="group">
    @can($permissionPrefix . '.view')
        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('view', { id: {{ $transformation->id }} })"
            class="btn btn-cef btn-cef-view"
            title="Ver"
            data-toggle="tooltip"
        >
            <i class="fas fa-eye"></i>
        </button>
    @endcan

    @can($permissionPrefix . '.delete')
        @if($transformation->status === 'confirmed')
            <button wire:click="$dispatch('confirmVoid', { id: {{ $transformation->id }} })"
                class="btn btn-cef btn-cef-delete"
                title="Anular"
                data-toggle="tooltip"
            >
                <i class="fas fa-ban"></i>
            </button>
        @else
            <span class="badge badge-secondary">Anulada</span>
        @endif
    @endcan
</div>
