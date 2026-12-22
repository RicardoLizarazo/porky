<div class="container-fluid">

    <div class="card mb-3">
        <div class="card-body">
            <div class="row align-items-end">
                <div class="col-md-4">
                    <label class="font-weight-bold">Semana</label>
                    <select class="form-control" wire:model.live="inventory_week_id">
                        @foreach($weeks as $w)
                            <option value="{{ $w->id }}">
                                {{ $w->start_date->format('d/m/Y') }} — {{ $w->end_date->format('d/m/Y') }}
                                ({{ $w->status === 'closed' ? 'Cerrada' : 'Abierta' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="button" class="btn btn-outline-success" wire:click="exportExcel">
                        <i class="fas fa-file-excel mr-1"></i> Exportar a Excel
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Informe Semanal de Rentabilidad</h3>
        </div>
        <div class="card-body">
            <table class="table table-bordered">
                <tbody>
                    <tr>
                        <td class="font-weight-bold">Ventas</td>
                        <td class="text-right">${{ number_format($figures['sales'], 2) }}</td>
                    </tr>
                    <tr>
                        <td>Costo de lo vendido</td>
                        <td class="text-right text-danger">-${{ number_format($figures['cogs'], 2) }}</td>
                    </tr>
                    <tr>
                        <td>Merma</td>
                        <td class="text-right text-danger">-${{ number_format($figures['waste'], 2) }}</td>
                    </tr>
                    <tr>
                        <td>Empaques</td>
                        <td class="text-right text-danger">-${{ number_format($figures['packaging'], 2) }}</td>
                    </tr>
                    <tr>
                        <td>Aseo</td>
                        <td class="text-right text-danger">-${{ number_format($figures['cleaning'], 2) }}</td>
                    </tr>
                    <tr>
                        <td>Mercado de empleados</td>
                        <td class="text-right text-danger">-${{ number_format($figures['employee_market'], 2) }}</td>
                    </tr>
                    <tr class="{{ $figures['utility'] >= 0 ? 'table-success' : 'table-danger' }}">
                        <td class="font-weight-bold">Utilidad</td>
                        <td class="text-right font-weight-bold">${{ number_format($figures['utility'], 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>
