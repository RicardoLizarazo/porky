{{-- Resumen por día de los domicilios entregados: cantidad, total y medios de pago --}}
@php $methods = $data['methods'] ?? []; @endphp

<div class="card">
    <div class="card-body table-responsive p-0">
        <table class="table table-sm table-hover mb-0">
            <thead class="thead-light">
                <tr>
                    <th>Día</th>
                    <th class="text-right">Pedidos</th>
                    @foreach($methods as $name)
                        <th class="text-right">{{ $name }}</th>
                    @endforeach
                    <th class="text-right" title="Lo cobrado por el servicio de domicilio (incluido en el total)">Domicilios</th>
                    <th class="text-right">Total</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($data['rows'] ?? [] as $row)
                    <tr wire:key="day-{{ $row['day'] }}">
                        <td class="text-nowrap">{{ $row['label'] }}</td>
                        <td class="text-right">{{ $row['orders'] }}</td>
                        @foreach($methods as $id => $name)
                            <td class="text-right">
                                {{ $row['methods'][$id] > 0 ? '$' . number_format($row['methods'][$id], 0, ',', '.') : '—' }}
                            </td>
                        @endforeach
                        <td class="text-right">${{ number_format($row['delivery_cost'], 0, ',', '.') }}</td>
                        <td class="text-right font-weight-bold">${{ number_format($row['total'], 0, ',', '.') }}</td>
                        <td class="text-right">
                            <a href="{{ route('delivery-close.print', ['date' => $row['day']]) }}" target="_blank"
                               class="btn btn-sm btn-outline-dark py-0" title="Imprimir cierre de este día">
                                <i class="fas fa-print"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($methods) + 5 }}" class="text-center text-muted">Sin domicilios entregados en el rango</td></tr>
                @endforelse
            </tbody>
            @if(count($data['rows'] ?? []) > 1)
                <tfoot class="font-weight-bold">
                    <tr>
                        <td>Total</td>
                        <td class="text-right">{{ $data['totals']['orders'] }}</td>
                        @foreach($methods as $id => $name)
                            <td class="text-right">${{ number_format($data['totals']['methods'][$id], 0, ',', '.') }}</td>
                        @endforeach
                        <td class="text-right">${{ number_format($data['totals']['delivery_cost'], 0, ',', '.') }}</td>
                        <td class="text-right">${{ number_format($data['totals']['total'], 0, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
<p class="text-muted small">Sólo domicilios entregados. Un pedido pagado con varios medios suma en cada uno su valor.</p>
