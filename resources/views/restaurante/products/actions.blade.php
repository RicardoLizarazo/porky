<div class="btn-group" role="group">
    @can('products.edit')
        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true })); $dispatch('edit', { id: {{ $product->id }} })"
            class="btn btn-cef btn-cef-edit"
            title="Editar"
            data-toggle="tooltip"
        >
            <i class="fas fa-edit"></i>
        </button>
    @endcan
    
    @can('products.edit')
        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true }));
                        $dispatch('product-options', { id: {{ $product->id }} })"
            class="btn btn-cef btn-secondary"
            title="Opciones"
            data-toggle="tooltip"
        >
            <i class="fas fa-sliders-h"></i>
        </button>
    @endcan

    @can('products.edit')
        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true }));
                        $dispatch('product-recipe', { id: {{ $product->id }} })"
            class="btn btn-cef btn-secondary"
            title="Ficha técnica"
            data-toggle="tooltip"
        >
            <i class="fas fa-clipboard-list"></i>
        </button>
    @endcan

    @can('products.delete')
        <button wire:click="$dispatch('delete', {{ $product->id }})"
            class="btn btn-cef btn-cef-delete"
            title="Eliminar"
            data-toggle="tooltip"
        >
            <i class="fas fa-trash-alt"></i>
        </button>
    @endcan
</div>