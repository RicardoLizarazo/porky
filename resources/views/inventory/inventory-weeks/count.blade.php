<div class="container-fluid">

    <div class="row mb-3">
        <div class="col-12">
            <a href="{{ route('inventory-weeks') }}" class="btn btn-secondary btn-sm mb-2">
                <i class="fas fa-arrow-left mr-1"></i> Volver a Cierre Semanal
            </a>
            <h4>
                Semana {{ $week->start_date->format('d/m/Y') }} — {{ $week->end_date->format('d/m/Y') }}
                @if($isClosed)
                    <span class="badge badge-success">Cerrada</span>
                @else
                    <span class="badge badge-warning">Abierta</span>
                @endif
            </h4>
        </div>
    </div>

    @if($isClosed)
        <div class="alert alert-success">
            Esta semana ya fue cerrada el {{ $week->closed_at?->format('d/m/Y H:i') }} por {{ $week->closedBy->name ?? '-' }}.
            El conteo capturado queda como referencia y no se puede modificar.
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Tipo</th>
                            <th>Stock del sistema</th>
                            <th style="width:160px;">Cantidad contada</th>
                            <th>Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                            @php $diff = $this->differenceFor($item->id); @endphp
                            <tr>
                                <td>{{ $item->name }}</td>
                                <td>{{ $item->type_label }}</td>
                                <td>{{ number_format($item->stock, 2) }} {{ $item->baseUnit->abbreviation ?? '' }}</td>
                                <td>
                                    <input type="number" step="0.0001" min="0"
                                           class="form-control form-control-sm"
                                           wire:model.live.debounce.400ms="counted.{{ $item->id }}"
                                           {{ $isClosed ? 'disabled' : '' }}>
                                </td>
                                <td>
                                    @if($diff)
                                        <span class="{{ $diff['value'] < 0 ? 'text-danger' : ($diff['value'] > 0 ? 'text-success' : '') }}">
                                            {{ $diff['quantity'] > 0 ? '+' : '' }}{{ number_format($diff['quantity'], 2) }} {{ $item->baseUnit->abbreviation ?? '' }}
                                            (${{ number_format($diff['value'], 2) }})
                                        </span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if(!$isClosed)
            <div class="card-footer d-flex justify-content-between">
                <button type="button" class="btn btn-outline-primary" wire:click="saveCounts">
                    <i class="fas fa-save mr-1"></i> Guardar conteo
                </button>

                <button type="button" class="btn btn-success" wire:click="$dispatch('confirmCloseWeek')">
                    <i class="fas fa-lock mr-1"></i> Cerrar semana
                </button>
            </div>
        @endif
    </div>

</div>
@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('counts-saved', () => {
            Swal.fire({ icon: 'success', title: 'Conteo guardado', showConfirmButton: false, timer: 1500 });
        });

        Livewire.on('confirmCloseWeek', () => {
            Swal.fire({
                title: '¿Cerrar esta semana?',
                text: 'El inventario del sistema se ajustará para que quede igual al conteo físico. No podrás volver a capturar el conteo de esta semana.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, cerrar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('closeWeek');
                }
            });
        });

        Livewire.on('week-closed', () => {
            Swal.fire({ icon: 'success', title: 'Semana cerrada', text: 'El inventario quedó ajustado al conteo físico.', showConfirmButton: false, timer: 2000 });
        });

        Livewire.on('error', (message) => {
            Swal.fire({ icon: 'error', title: 'No se pudo completar la acción', text: Array.isArray(message) ? message[0] : message });
        });
    });
</script>
@endpush
