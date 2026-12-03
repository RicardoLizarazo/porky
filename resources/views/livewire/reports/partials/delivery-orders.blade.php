{{-- Pedidos de domicilio con su detalle y las modificaciones de las picadas --}}
<div class="row">
    <div class="col-6 col-md-3 mb-3">
        <div class="card h-100"><div class="card-body py-2">
            <small class="text-muted d-block">Pedidos</small>
            <strong class="h4">{{ number_format($data['orders'] ?? 0, 0, ',', '.') }}</strong>
        </div></div>
    </div>
    <div class="col-6 col-md-3 mb-3">
        <div class="card h-100"><div class="card-body py-2">
            <small class="text-muted d-block">Entregados</small>
            <strong class="h4">{{ number_format($data['delivered'] ?? 0, 0, ',', '.') }}</strong>
        </div></div>
    </div>
    <div class="col-6 col-md-3 mb-3">
        <div class="card h-100"><div class="card-body py-2">
            <small class="text-muted d-block">Total entregados</small>
            <strong class="h4">${{ number_format($data['total'] ?? 0, 0, ',', '.') }}</strong>
        </div></div>
    </div>
    <div class="col-6 col-md-3 mb-3">
        <div class="card h-100"><div class="card-body py-2">
            <small class="text-muted d-block">Picadas modificadas</small>
            <strong class="h4">{{ number_format($data['modified'] ?? 0, 0, ',', '.') }}</strong>
        </div></div>
    </div>
</div>

@if($data['truncated'] ?? false)
    <div class="alert alert-info py-2 small">
        En pantalla se muestran los {{ count($data['rows']) }} pedidos más recientes. El Excel trae los
        {{ number_format($data['orders'], 0, ',', '.') }} del rango.
    </div>
@endif

<div class="card">
    <div class="card-body table-responsive p-0">
        <table class="table table-sm mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Pedido</th>
                    <th>Cliente</th>
                    <th>Productos</th>
                    <th>Medio de pago</th>
                    <th>Domiciliario</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['rows'] ?? [] as $order)
                    <tr class="{{ $order['delivered'] ? '' : 'text-muted' }}" wire:key="dom-{{ $order['id'] }}">
                        <td class="text-nowrap">
                            <strong>#{{ $order['id'] }}</strong>
                            <small class="d-block">{{ $order['date'] }}</small>
                            <span class="badge badge-{{ $order['delivered'] ? 'success' : 'secondary' }}">{{ $order['status'] }}</span>
                        </td>
                        <td>
                            {{ $order['customer'] }}
                            <small class="d-block text-muted">{{ $order['phone'] }} · {{ $order['type'] }}</small>
                        </td>
                        <td class="small">
                            @foreach($order['lines'] as $line)
                                <div>
                                    {{ (float) $line['quantity'] }} × {{ $line['product'] }}
                                    @if($line['base_price'] !== null)
                                        <span class="badge badge-warning">Modificada</span>
                                    @endif
                                    — ${{ number_format($line['subtotal'], 0, ',', '.') }}
                                </div>
                                @foreach($line['modifications'] as $change)
                                    <div class="text-warning-emphasis pl-3" style="color:#8e6a00;">* {{ $change }}</div>
                                @endforeach
                            @endforeach
                        </td>
                        <td class="small">
                            @foreach($order['payments'] as $payment)
                                <div>
                                    {{ $payment['name'] }}
                                    @if(count($order['payments']) > 1)
                                        ${{ number_format($payment['amount'], 0, ',', '.') }}
                                    @endif
                                </div>
                            @endforeach
                        </td>
                        <td class="small">{{ $order['delivery'] }}</td>
                        <td class="text-right text-nowrap">
                            <strong>${{ number_format($order['total'], 0, ',', '.') }}</strong>
                            @if($order['delivery_cost'] > 0)
                                <small class="d-block text-muted">Domicilio ${{ number_format($order['delivery_cost'], 0, ',', '.') }}</small>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted">Sin pedidos de domicilio en el rango</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
