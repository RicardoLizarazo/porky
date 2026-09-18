<div class="btn-group" role="group">
    @can('inventory_items.edit')
        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('edit', { id: {{ $item->id }} })"
            class="btn btn-cef btn-cef-edit"
            title="Editar"
            data-toggle="tooltip"
        >
            <i class="fas fa-edit"></i>
        </button>
    @endcan

    @if($item->type === 'prepared')
        @can('inventory_items.edit')
            <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true }));
                            $dispatch('inventory-item-batch-recipe', { id: {{ $item->id }} })"
                class="btn btn-cef btn-secondary"
                title="Ficha de producción"
                data-toggle="tooltip"
            >
                <i class="fas fa-flask"></i>
            </button>
        @endcan
    @endif

    @can('inventory_items.delete')
        <button wire:click="$dispatch('delete', {{ $item->id }})"
            class="btn btn-cef btn-cef-delete"
            title="Eliminar"
            data-toggle="tooltip"
        >
            <i class="fas fa-trash-alt"></i>
        </button>
    @endcan
</div>
