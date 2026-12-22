<div class="btn-group" role="group">
    @can('inventory_weeks.view')
        <a href="{{ route('inventory-weeks.count', $week->id) }}"
            class="btn btn-cef btn-cef-edit"
            title="{{ $week->status === 'closed' ? 'Ver detalle' : 'Capturar conteo' }}"
            data-toggle="tooltip"
        >
            <i class="fas {{ $week->status === 'closed' ? 'fa-eye' : 'fa-clipboard-check' }}"></i>
        </a>

        <a href="{{ route('inventory-weeks.count-sheet', $week->id) }}"
            target="_blank"
            class="btn btn-cef btn-secondary"
            title="Imprimir planilla de conteo"
            data-toggle="tooltip"
        >
            <i class="fas fa-print"></i>
        </a>
    @endcan
</div>
