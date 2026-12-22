{{-- Filtros en línea al lado del buscador (área toolbar-left-end de OrdersTable) --}}
<div class="orders-filters">
    @foreach ($this->getVisibleFilters() as $filter)
        <div @class([
                'orders-filters__item',
                'orders-filters__item--date' => $filter instanceof \Rappasoft\LaravelLivewireTables\Views\Filters\DateFilter,
            ])
            wire:key="{{ $this->getTableName() }}-inline-filter-{{ $filter->getKey() }}">
            {{ $filter->setGenericDisplayData($this->getFilterGenericData)->render() }}
        </div>
    @endforeach

    <button type="button" class="btn btn-outline-secondary orders-filters__clear" wire:click="clearOrderFilters"
            title="Limpiar filtros" aria-label="Limpiar filtros">
        <i class="fas fa-eraser"></i>
    </button>
</div>
