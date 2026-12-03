<div>

    <!-- FILTROS -->
    <div class="d-flex flex-wrap gap-2 mb-3" style="gap: .5rem;">
        <input type="date" wire:model="from" class="form-control" style="max-width: 170px;" title="Desde">
        <input type="date" wire:model="to" class="form-control" style="max-width: 170px;" title="Hasta">

        <select wire:model="report" class="form-control" style="max-width: 260px;">
            <optgroup label="Generales">
                <option value="products">Productos</option>
                <option value="customers">Clientes</option>
            </optgroup>
            <optgroup label="Domicilios">
                <option value="delivery_orders">Pedidos de domicilio (detalle)</option>
                <option value="delivery_daily">Resumen diario de domicilios</option>
                <option value="payments">Ventas por medio de pago</option>
                <option value="modified_picadas">Picadas modificadas</option>
                <option value="delivery">Domiciliarios</option>
                <option value="delivery_detail">Domiciliario detallado</option>
            </optgroup>
        </select>

        @if($report === 'products')
            <select wire:model.live="sortByUtility" class="form-control" style="max-width: 230px;">
                <option value="0">Más vendidos (cantidad)</option>
                <option value="1">Más rentables (utilidad)</option>
            </select>
        @endif

        @if($report === 'modified_picadas')
            <select wire:model.live="channel" class="form-control" style="max-width: 180px;">
                <option value="delivery">Domicilios</option>
                <option value="tables">Mesas</option>
                <option value="all">Domicilios y mesas</option>
            </select>
        @endif

        <button wire:click="generate" class="btn btn-primary">
            Generar
        </button>

        <button wire:click="export" class="btn btn-success">
            <i class="fas fa-file-excel mr-1"></i> Exportar
        </button>
    </div>

    <div wire:loading.delay class="text-muted small mb-2">
        <span class="spinner-border spinner-border-sm"></span> Generando…
    </div>

    @if(!$from && !$to)
        <p class="text-muted small mb-2">Sin fechas: se muestra todo el histórico.</p>
    @endif

    @script
    <script>
        $wire.on('report-error', (event) => {
            Swal.fire({ icon: 'warning', title: 'Rango muy amplio', text: event.message });
        });
    </script>
    @endscript

    @switch($report)
        @case('delivery_orders')
            @include('livewire.reports.partials.delivery-orders')
            @break

        @case('delivery_daily')
            @include('livewire.reports.partials.delivery-daily')
            @break

        @case('payments')
            @include('livewire.reports.partials.delivery-payments')
            @break

        @case('modified_picadas')
            @include('livewire.reports.partials.modified-picadas')
            @break

        @default
    <!-- TABLA DINÁMICA -->
    <div class="card">
        <div class="card-body table-responsive">

            @if($report !== 'delivery_detail')
            <table class="table table-sm">
                <thead>
                    <tr>
                        @if($report === 'products')
                            <th>Producto</th>
                            <th>Cantidad</th>
                            <th>Total</th>
                            <th>Promedio</th>
                            <th>Costo</th>
                            <th>Utilidad</th>
                            <th>Utilidad %</th>
                            <th title="Picadas armadas a la medida del cliente">Modificadas</th>
                            <th title="Lo que se cobró de más (o de menos) por las modificaciones">Ajuste</th>
                        @endif

                        @if($report === 'customers')
                            <th>Cliente</th>
                            <th>Email</th>
                            <th>Pedidos</th>
                            <th>Total</th>
                            <th>Promedio</th>
                        @endif

                        @if($report === 'delivery')
                            <th>Domiciliario</th>
                            <th>Medio de pago</th>
                            <th>Pedidos</th>
                            <th>Total</th>
                        @endif
                    </tr>
                </thead>

                <tbody>
                    @forelse($data as $row)
                        <tr>

                            @if($report === 'products')
                                <td>{{ $row->name }}</td>
                                <td>{{ $row->quantity }}</td>
                                <td>${{ number_format($row->total, 0) }}</td>
                                <td>${{ number_format($row->avg_price, 0) }}</td>
                                <td class="text-danger">${{ number_format($row->cost, 0) }}</td>
                                <td class="font-weight-bold {{ $row->utility >= 0 ? 'text-success' : 'text-danger' }}">
                                    ${{ number_format($row->utility, 0) }}
                                </td>
                                <td>{{ number_format($row->utility_percent, 1) }}%</td>
                                <td>{{ $row->modified > 0 ? (float) $row->modified : '' }}</td>
                                <td>
                                    @if($row->modified > 0)
                                        {{ $row->adjustment < 0 ? '−' : '+' }}${{ number_format(abs($row->adjustment), 0) }}
                                    @endif
                                </td>
                            @endif

                            @if($report === 'customers')
                                <td>{{ $row->name }}</td>
                                <td>{{ $row->email }}</td>
                                <td>{{ $row->orders }}</td>
                                <td>${{ number_format($row->total, 0) }}</td>
                                <td>${{ number_format($row->avg, 0) }}</td>
                            @endif

                            @if($report === 'delivery')
                                <td>{{ $row->delivery }}</td>
                                <td>{{ $row->payment_method }}</td>
                                <td>{{ $row->orders }}</td>
                                <td>${{ number_format($row->total, 0) }}</td>
                            @endif

                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center">
                                Sin datos
                            </td>
                        </tr>
                    @endforelse
                </tbody>

            </table>
            @endif

            @if($report === 'delivery_detail')

            <div class="row">
                @forelse($data as $delivery => $orders)

                    <div class="col-md-4 mb-3">
                        <div class="card shadow-sm h-100">

                            <!-- HEADER -->
                            <div class="card-header bg-dark text-white">
                                <strong>{{ $delivery }}</strong><br>
                                <small>
                                    {{ $orders->count() }} pedidos |
                                    ${{ number_format($orders->sum('total'), 0) }}
                                </small>
                            </div>

                            <!-- BODY -->
                            <div class="card-body p-2" style="max-height: 300px; overflow:auto;">

                                @foreach($orders as $order)
                                    <div class="border-bottom mb-2 pb-1">

                                        <div class="d-flex justify-content-between">
                                            <strong>#{{ $order->id }}</strong>
                                            <span>${{ number_format($order->total, 0) }}</span>
                                        </div>

                                        <div class="small text-muted">
                                            {{ $order->customer }}
                                        </div>

                                        <div class="small">
                                            {{ $order->payment_method }}
                                        </div>

                                    </div>
                                @endforeach

                            </div>

                        </div>
                    </div>

                @empty
                    <div class="col-12 text-center">
                        Sin datos
                    </div>
                @endforelse
            </div>

            @endif

        </div>
    </div>
    @endswitch

</div>
