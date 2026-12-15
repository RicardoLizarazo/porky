{{-- Picadas modificadas: qué se cambió, por qué y cuántas veces --}}
<div class="row">
    <div class="col-lg-7 mb-3">
        <div class="card h-100">
            <div class="card-header"><strong>Cambios más pedidos</strong></div>
            <div class="card-body table-responsive p-0" style="max-height: 560px;">
                <table class="table table-sm mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Picada</th>
                            <th>Cambio</th>
                            <th class="text-right">Veces</th>
                            <th class="text-right" title="Lo cobrado (+) o descontado (−) por este cambio, sin redondeo">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($data['changes'] ?? [] as $change)
                            <tr>
                                <td class="small">{{ $change['picada'] }}</td>
                                <td>
                                    <span class="badge badge-{{ match($change['type']) {
                                        'Cambió' => 'info', 'Quitó' => 'danger', 'Aumentó', 'Aumentó reemplazo' => 'success', default => 'secondary'
                                    } }}">{{ $change['type'] }}</span>
                                    {{ $change['component'] }}
                                    @if($change['by'] !== '—')
                                        <i class="fas fa-arrow-right mx-1 text-muted"></i> {{ $change['by'] }}
                                    @endif
                                </td>
                                <td class="text-right">{{ (float) $change['times'] }}</td>
                                <td class="text-right text-nowrap">
                                    @if(abs($change['value']) >= 1)
                                        {{ $change['value'] < 0 ? '−' : '+' }}${{ number_format(abs($change['value']), 0, ',', '.') }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">Sin picadas modificadas en el rango</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5 mb-3">
        <div class="card h-100">
            <div class="card-header"><strong>Por picada</strong></div>
            <div class="card-body table-responsive p-0">
                <table class="table table-sm mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Picada</th>
                            <th class="text-right">Vendidas</th>
                            <th class="text-right">Modificadas</th>
                            <th class="text-right">Ajuste</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($data['summary'] ?? [] as $row)
                            <tr>
                                <td class="small">{{ $row['name'] }}</td>
                                <td class="text-right">{{ (float) $row['sold'] }}</td>
                                <td class="text-right">
                                    {{ (float) $row['modified'] }}
                                    <small class="text-muted">({{ number_format($row['percent'], 0) }}%)</small>
                                </td>
                                <td class="text-right text-nowrap">
                                    {{ $row['adjustment'] < 0 ? '−' : '+' }}${{ number_format(abs($row['adjustment']), 0, ',', '.') }}
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted">—</td></tr>
                        @endforelse
                    </tbody>
                    @if(!empty($data['summary']))
                        <tfoot class="font-weight-bold">
                            <tr>
                                <td>Total</td>
                                <td class="text-right">{{ (float) $data['totals']['sold'] }}</td>
                                <td class="text-right">{{ (float) $data['totals']['modified'] }}</td>
                                <td class="text-right text-nowrap">
                                    {{ $data['totals']['adjustment'] < 0 ? '−' : '+' }}${{ number_format(abs($data['totals']['adjustment']), 0, ',', '.') }}
                                </td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
</div>
<p class="text-muted small">
    Sólo pedidos entregados. "Veces" cuenta unidades: dos picadas iguales con el mismo cambio suman 2,
    y cambiar las dos longanizas de una picada también.
    "Vendidas" cuenta sólo las picadas que tuvieron al menos una modificada.
</p>
