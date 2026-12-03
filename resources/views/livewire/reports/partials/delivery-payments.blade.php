{{-- Ventas de domicilio por medio de pago (pagos divididos en cada medio con su valor) --}}
<div class="card">
    <div class="card-body table-responsive p-0">
        <table class="table table-sm mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Medio de pago</th>
                    <th class="text-right">Pedidos</th>
                    <th class="text-right" title="Pedidos pagados con este y otro medio">Con pago dividido</th>
                    <th class="text-right">Valor recibido</th>
                    <th style="width: 30%;">% del total</th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['rows'] ?? [] as $row)
                    <tr>
                        <td><strong>{{ $row['name'] }}</strong></td>
                        <td class="text-right">{{ number_format($row['orders'], 0, ',', '.') }}</td>
                        <td class="text-right">{{ $row['split_orders'] ?: '—' }}</td>
                        <td class="text-right">${{ number_format($row['total'], 0, ',', '.') }}</td>
                        <td>
                            <div class="d-flex align-items-center" style="gap:.5rem;">
                                <div class="progress flex-grow-1" style="height: 8px;">
                                    <div class="progress-bar" style="width: {{ $row['percent'] }}%"></div>
                                </div>
                                <small class="text-nowrap">{{ number_format($row['percent'], 1, ',', '.') }}%</small>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted">Sin domicilios entregados en el rango</td></tr>
                @endforelse
            </tbody>
            @if(!empty($data['rows']))
                <tfoot class="font-weight-bold">
                    <tr>
                        <td>Total</td>
                        <td class="text-right">{{ number_format($data['orders'], 0, ',', '.') }}</td>
                        <td></td>
                        <td class="text-right">${{ number_format($data['total'], 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
<p class="text-muted small">
    Sólo domicilios entregados. Un pedido pagado con dos medios cuenta en ambos con el valor de cada uno,
    por eso la suma de la columna Pedidos puede ser mayor al total.
</p>
