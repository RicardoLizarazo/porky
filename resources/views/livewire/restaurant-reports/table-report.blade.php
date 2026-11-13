{{-- resources/views/livewire/restaurant-reports/table-report.blade.php --}}
<div class="container-fluid">

    <div class="card card-primary">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-filter mr-2"></i>
                Filtros
            </h3>
        </div>

        <div class="card-body">
            <div class="row">

                <div class="col-6 col-md-3">
                    <label>Sede</label>
                    <select class="form-control" wire:model.live="location_id">
                        <option value="">Todas las sedes</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}">{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3">
                    <label>Piso</label>
                    <select class="form-control" wire:model.live="floor_id">
                        <option value="">Todos los pisos</option>
                        @foreach($floors as $floor)
                            <option value="{{ $floor->id }}">{{ $floor->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3">
                    <label>Desde</label>
                    <input type="date" class="form-control" wire:model.live="date_from">
                </div>

                <div class="col-6 col-md-3">
                    <label>Hasta</label>
                    <input type="date" class="form-control" wire:model.live="date_to">
                </div>

            </div>
        </div>
    </div>

    <div class="card card-warning">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-chair mr-2"></i>
                Ventas por Mesa
            </h3>

            <div class="card-tools">
                <button wire:click="exportExcel" class="btn btn-success btn-sm">
                    <i class="fas fa-file-excel mr-1"></i>
                    Exportar Excel
                </button>
            </div>
        </div>

        <div class="card-body table-responsive">
            <table class="table table-sm table-striped">
                <thead>
                    <tr>
                        <th>Mesa</th>
                        <th>Piso</th>
                        <th class="text-right">Pedidos</th>
                        @foreach($paymentMethods as $method)
                            <th class="text-right">{{ $method }}</th>
                        @endforeach
                        <th class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($salesByTable as $row)
                        <tr>
                            <td>{{ $row->table_name ?? 'Sin mesa' }}</td>
                            <td>{{ $row->floor_name ?? '-' }}</td>
                            <td class="text-right">{{ $row->orders_count }}</td>
                            @foreach($paymentMethods as $method)
                                <td class="text-right">
                                    $ {{ number_format($row->payments[$method], 0, ',', '.') }}
                                </td>
                            @endforeach
                            <td class="text-right font-weight-bold">
                                $ {{ number_format($row->total, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 4 + count($paymentMethods) }}" class="text-center">
                                Sin informaci車n
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>