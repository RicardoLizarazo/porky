<div class="container-fluid">

    <div class="card mb-3">
        <div class="card-body">
            <div class="row align-items-end">
                <div class="col-md-4">
                    <label class="font-weight-bold">Producto</label>
                    <select class="form-control" wire:model.live="inventory_item_id">
                        <option value="">Todos</option>
                        @foreach($items as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="font-weight-bold">Desde</label>
                    <input type="date" class="form-control" wire:model.live="date_from">
                </div>
                <div class="col-md-3">
                    <label class="font-weight-bold">Hasta</label>
                    <input type="date" class="form-control" wire:model.live="date_to">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-outline-success btn-block" wire:click="exportExcel">
                        <i class="fas fa-file-excel mr-1"></i> Excel
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-info">
        Valor total perdido en el rango seleccionado: <strong>${{ number_format($totalValue, 2) }}</strong>
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Informe de Merma</h3>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Producto</th>
                            <th>Origen</th>
                            <th>Cantidad perdida</th>
                            <th>Valor perdido</th>
                            <th>% sobre lo comprado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td>{{ \Carbon\Carbon::parse($row->date)->format('d/m/Y') }}</td>
                                <td>{{ $row->product }}</td>
                                <td>{{ $row->source }}</td>
                                <td>{{ number_format($row->quantity, 2) }}</td>
                                <td>${{ number_format($row->value, 2) }}</td>
                                <td>{{ $row->percent !== null ? number_format($row->percent, 1) . '%' : '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted">Sin registros en este rango.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
