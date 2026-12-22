<div class="btn-group" role="group">
    @can('production_batches.view')
        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('view', { id: {{ $batch->id }} })"
            class="btn btn-cef btn-cef-view"
            title="Ver"
            data-toggle="tooltip"
        >
            <i class="fas fa-eye"></i>
        </button>
    @endcan

    @can('production_batches.delete')
        @if($batch->status === 'confirmed')
            <button wire:click="$dispatch('confirmVoid', { id: {{ $batch->id }} })"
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
