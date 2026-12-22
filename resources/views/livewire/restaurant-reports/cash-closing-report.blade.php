{{-- resources/views/livewire/restaurant-reports/cash-closing-report.blade.php --}}
<div class="container-fluid">

    {{-- ===================== FILTROS ===================== --}}
    <div class="card card-primary">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-filter mr-2"></i>
                Filtros
            </h3>
        </div>

        <div class="card-body">
            <div class="row">

                <div class="col-6 col-md-3 col-lg-2">
                    <label>Sede</label>
                    <select class="form-control" wire:model.live="location_id">
                        <option value="">Todas las sedes</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <label>Piso</label>
                    <select class="form-control" wire:model.live="floor_id">
                        <option value="">Todos los pisos</option>
                        @foreach($floors as $floor)
                            <option value="{{ $floor->id }}">{{ $floor->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <label>Caja</label>
                    <select class="form-control" wire:model.live="cash_register_id">
                        <option value="">Todas las cajas</option>
                        @foreach($cashRegisters as $register)
                            <option value="{{ $register->id }}">{{ $register->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3 col-lg-2">
                    <label>Cajero</label>
                    <select class="form-control" wire:model.live="user_id">
                        <option value="">Todos</option>
                        @foreach($cashiers as $cashier)
                            <option value="{{ $cashier->id }}">{{ $cashier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-4 col-md-4 col-lg-2">
                    <label>Estado</label>
                    <select class="form-control" wire:model.live="status">
                        <option value="closed">Cerradas</option>
                        <option value="open">Abiertas</option>
                        <option value="all">Todas</option>
                    </select>
                </div>

                <div class="col-4 col-md-4 col-lg-1">
                    <label>Desde</label>
                    <input type="date" class="form-control" wire:model.live="date_from">
                </div>

                <div class="col-4 col-md-4 col-lg-1">
                    <label>Hasta</label>
                    <input type="date" class="form-control" wire:model.live="date_to">
                </div>

            </div>

            <small class="text-muted">
                Las fechas se filtran por la fecha de cierre (o de apertura, si la caja sigue abierta).
            </small>
        </div>
    </div>

    {{-- ===================== RESUMEN ===================== --}}
    <div class="row">

        <div class="col-6 col-lg-3">
            <div class="small-box bg-info">
                <div class="inner">
                    <h4>{{ $totals['sessions'] ?? 0 }}</h4>
                    <p>Turnos de caja · {{ $totals['orders'] ?? 0 }} pedidos</p>
                </div>
                <div class="icon"><i class="fas fa-cash-register"></i></div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="small-box bg-success">
                <div class="inner">
                    <h4>$ {{ number_format($totals['sales'] ?? 0, 0, ',', '.') }}</h4>
                    <p>Total ventas</p>
                </div>
                <div class="icon"><i class="fas fa-dollar-sign"></i></div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="small-box bg-danger">
                <div class="inner">
                    <h4>$ {{ number_format(abs($totals['shortage'] ?? 0), 0, ',', '.') }}</h4>
                    <p>Faltantes ({{ $totals['shortage_count'] ?? 0 }} cierres)</p>
                </div>
                <div class="icon"><i class="fas fa-arrow-down"></i></div>
            </div>
        </div>

        <div class="col-6 col-lg-3">
            <div class="small-box bg-warning">
                <div class="inner">
                    <h4>$ {{ number_format($totals['surplus'] ?? 0, 0, ',', '.') }}</h4>
                    <p>Sobrantes</p>
                </div>
                <div class="icon"><i class="fas fa-arrow-up"></i></div>
            </div>
        </div>

    </div>

    {{-- ===================== LISTADO ===================== --}}
    <div class="card card-warning">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-cash-register mr-2"></i>
                Cierres de Caja
            </h3>

            <div class="card-tools">
                <button wire:click="exportExcel" class="btn btn-success btn-sm">
                    <i class="fas fa-file-excel mr-1"></i>
                    Exportar Excel
                </button>
            </div>
        </div>

        <div class="card-body table-responsive p-0">
            <table class="table table-sm table-striped table-hover text-nowrap mb-0">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Caja</th>
                        <th>Cajero</th>
                        <th>Apertura</th>
                        <th>Cierre</th>
                        <th class="text-right">Base</th>
                        @foreach($paymentMethods as $method)
                            <th class="text-right">{{ $method }}</th>
                        @endforeach
                        <th class="text-right">Total ventas</th>
                        <th class="text-right">Esperado</th>
                        <th class="text-right">Contado</th>
                        <th class="text-right">Diferencia</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sessions as $row)
                        <tr wire:key="session-{{ $row['id'] }}">
                            <td>{{ $row['id'] }}</td>
                            <td>
                                {{ $row['cash_register'] }}
                                <br><small class="text-muted">{{ $row['floor'] }}</small>
                            </td>
                            <td>{{ $row['cashier'] }}</td>
                            <td>{{ $row['opened_at'] }}</td>
                            <td>
                                @if($row['is_open'])
                                    <span class="badge badge-info">Abierta</span>
                                @else
                                    {{ $row['closed_at'] }}
                                @endif
                            </td>
                            <td class="text-right">$ {{ number_format($row['opening_amount'], 0, ',', '.') }}</td>
                            @foreach($paymentMethods as $method)
                                <td class="text-right">
                                    $ {{ number_format($row['payments'][$method] ?? 0, 0, ',', '.') }}
                                </td>
                            @endforeach
                            <td class="text-right font-weight-bold">
                                $ {{ number_format($row['sales_total'], 0, ',', '.') }}
                            </td>
                            <td class="text-right">$ {{ number_format($row['expected_cash'], 0, ',', '.') }}</td>
                            <td class="text-right">
                                @if($row['counted_cash'] === null)
                                    -
                                @else
                                    $ {{ number_format($row['counted_cash'], 0, ',', '.') }}
                                @endif
                            </td>
                            <td class="text-right">
                                @if($row['difference'] === null)
                                    -
                                @elseif($row['difference'] < 0)
                                    <span class="badge badge-danger">
                                        -$ {{ number_format(abs($row['difference']), 0, ',', '.') }}
                                    </span>
                                @elseif($row['difference'] > 0)
                                    <span class="badge badge-warning">
                                        +$ {{ number_format($row['difference'], 0, ',', '.') }}
                                    </span>
                                @else
                                    <span class="badge badge-success">Cuadrada</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <button class="btn btn-xs btn-info" title="Ver detalle"
                                        wire:click="showDetail({{ $row['id'] }})">
                                    <i class="fas fa-eye"></i>
                                </button>
                                @unless($row['is_open'])
                                    <a href="{{ route('cash.close.print', $row['id']) }}" target="_blank"
                                       class="btn btn-xs btn-secondary" title="Reimprimir cierre">
                                        <i class="fas fa-print"></i>
                                    </a>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 11 + count($paymentMethods) }}" class="text-center">
                                Sin información
                            </td>
                        </tr>
                    @endforelse
                </tbody>

                @if(count($sessions))
                    <tfoot>
                        <tr class="font-weight-bold bg-light">
                            <td colspan="6" class="text-right">Totales</td>
                            @foreach($paymentMethods as $method)
                                <td class="text-right">
                                    $ {{ number_format($totals['payments'][$method] ?? 0, 0, ',', '.') }}
                                </td>
                            @endforeach
                            <td class="text-right">$ {{ number_format($totals['sales'] ?? 0, 0, ',', '.') }}</td>
                            <td colspan="5"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    {{-- ===================== MODAL DETALLE ===================== --}}
    <div class="modal fade" id="cashClosingDetailModal" tabindex="-1" wire:ignore.self>
        <div class="modal-dialog modal-dialog-scrollable">
            <div class="modal-content">

                @if($detail)
                    <div class="modal-header bg-warning">
                        <h5 class="modal-title">
                            <i class="fas fa-cash-register mr-2"></i>
                            Cierre #{{ $detail['id'] }} · {{ $detail['cash_register'] }}
                        </h5>
                        <button type="button" class="close" data-dismiss="modal">
                            <span>&times;</span>
                        </button>
                    </div>

                    <div class="modal-body">

                        <table class="table table-sm mb-3">
                            <tr><th>Piso</th><td>{{ $detail['floor'] }}</td></tr>
                            <tr><th>Cajero</th><td>{{ $detail['cashier'] }}</td></tr>
                            <tr><th>Apertura</th><td>{{ $detail['opened_at'] }}</td></tr>
                            <tr>
                                <th>Cierre</th>
                                <td>{{ $detail['is_open'] ? 'Caja abierta' : $detail['closed_at'] }}</td>
                            </tr>
                            @if($detail['closed_by'])
                                <tr><th>Cerrado por</th><td>{{ $detail['closed_by'] }}</td></tr>
                            @endif
                            <tr><th>Pedidos cobrados</th><td>{{ $detail['orders_count'] }}</td></tr>
                        </table>

                        <h6 class="font-weight-bold">Ventas por medio de pago</h6>
                        <table class="table table-sm mb-3">
                            @foreach($detail['payments'] as $method => $amount)
                                <tr>
                                    <td>{{ $method }}</td>
                                    <td class="text-right">$ {{ number_format($amount, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                            <tr class="font-weight-bold">
                                <td>Total ventas</td>
                                <td class="text-right">$ {{ number_format($detail['sales_total'], 0, ',', '.') }}</td>
                            </tr>
                        </table>

                        <h6 class="font-weight-bold">Cuadre de efectivo</h6>
                        <table class="table table-sm mb-3">
                            <tr>
                                <td>Base inicial</td>
                                <td class="text-right">$ {{ number_format($detail['opening_amount'], 0, ',', '.') }}</td>
                            </tr>
                            <tr>
                                <td>+ Ventas en efectivo</td>
                                <td class="text-right">$ {{ number_format($detail['payments']['Efectivo'] ?? 0, 0, ',', '.') }}</td>
                            </tr>
                            <tr class="font-weight-bold">
                                <td>Efectivo esperado</td>
                                <td class="text-right">$ {{ number_format($detail['expected_cash'], 0, ',', '.') }}</td>
                            </tr>
                            @unless($detail['is_open'])
                                <tr>
                                    <td>Efectivo contado</td>
                                    <td class="text-right">$ {{ number_format($detail['counted_cash'], 0, ',', '.') }}</td>
                                </tr>
                                <tr class="font-weight-bold
                                    {{ $detail['difference'] < 0 ? 'text-danger' : ($detail['difference'] > 0 ? 'text-warning' : 'text-success') }}">
                                    <td>
                                        {{ $detail['difference'] < 0 ? 'Faltante' : ($detail['difference'] > 0 ? 'Sobrante' : 'Diferencia') }}
                                    </td>
                                    <td class="text-right">$ {{ number_format(abs($detail['difference']), 0, ',', '.') }}</td>
                                </tr>
                            @endunless
                        </table>

                        @if($detail['opening_notes'])
                            <h6 class="font-weight-bold">Observaciones de apertura</h6>
                            <p class="text-muted" style="white-space: pre-line">{{ $detail['opening_notes'] }}</p>
                        @endif

                        @if($detail['closing_notes'])
                            <h6 class="font-weight-bold">Observaciones de cierre</h6>
                            <p class="text-muted" style="white-space: pre-line">{{ $detail['closing_notes'] }}</p>
                        @endif
                    </div>

                    <div class="modal-footer">
                        @unless($detail['is_open'])
                            <a href="{{ route('cash.close.print', $detail['id']) }}" target="_blank"
                               class="btn btn-secondary">
                                <i class="fas fa-print mr-1"></i>
                                Reimprimir cierre
                            </a>
                        @endunless
                        <button type="button" class="btn btn-default" data-dismiss="modal">Cerrar</button>
                    </div>
                @endif

            </div>
        </div>
    </div>

</div>

@push('script')
<script>
document.addEventListener('livewire:init', () => {
    Livewire.on('open-cash-closing-detail', () => {
        $('#cashClosingDetailModal').modal('show');
    });
});
</script>
@endpush
