<div class="modal fade" id="modal-create" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-recycle mr-2"></i>
                    Registrar Merma / Alistamiento
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="store">
                <div class="modal-body">

                    <small class="text-muted d-block mb-3">
                        Registra cuánto entró a alistar y cuánto quedó realmente aprovechable. El sistema
                        reparte el costo pagado entre lo que sí sirve — ese es el costo que debe usarse
                        para poner precios de venta.
                    </small>

                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Producto que se alistó</label>
                            <select class="form-control @error('source_inventory_item_id') is-invalid @enderror"
                                    wire:model.live="source_inventory_item_id">
                                <option value="">Seleccione...</option>
                                @foreach($items as $item)
                                    <option value="{{ $item->id }}">
                                        {{ $item->name }} (costo actual: ${{ number_format($item->average_cost, 2) }}/{{ $item->baseUnit->abbreviation ?? '' }})
                                    </option>
                                @endforeach
                            </select>
                            @error('source_inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="col-md-6">
                            <label class="font-weight-bold">Cantidad procesada</label>
                            <input type="number" step="0.0001" min="0"
                                   class="form-control @error('source_quantity') is-invalid @enderror"
                                   wire:model.live.debounce.400ms="source_quantity">
                            @error('source_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="row mt-2">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Producto resultante (aprovechable)</label>
                            <select class="form-control @error('output_inventory_item_id') is-invalid @enderror"
                                    wire:model.defer="output_inventory_item_id">
                                <option value="">Seleccione...</option>
                                @foreach($items as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                                @endforeach
                            </select>
                            <small class="text-muted">Por defecto es el mismo producto; cámbialo si queda con otro nombre (ej. Yuca Cruda → Yuca Pelada).</small>
                            @error('output_inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="col-md-6">
                            <label class="font-weight-bold">Cantidad aprovechable</label>
                            <input type="number" step="0.0001" min="0"
                                   class="form-control @error('output_quantity') is-invalid @enderror"
                                   wire:model.live.debounce.400ms="output_quantity">
                            @error('output_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if($sourceItem && $source_quantity && $output_quantity)
                        <div class="alert alert-info mt-3">
                            <strong>Merma:</strong> {{ number_format($wasteQuantity, 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }}
                            &nbsp;|&nbsp;
                            <strong>Costo recuperado:</strong> ${{ number_format($recoveredCost, 2) }} por unidad
                            <span class="text-muted">(antes ${{ number_format($sourceItem->average_cost, 2) }})</span>
                        </div>
                    @endif

                    <div class="row mt-2">
                        <div class="col-md-6">
                            <label class="font-weight-bold">Motivo</label>
                            <select class="form-control" wire:model.defer="reason">
                                @foreach($reasons as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="font-weight-bold">Fecha</label>
                            <input type="date"
                                   class="form-control @error('event_date') is-invalid @enderror"
                                   wire:model.defer="event_date">
                            @error('event_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="form-group mt-2">
                        <label class="font-weight-bold">Notas</label>
                        <textarea class="form-control" rows="2" wire:model.defer="notes"></textarea>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>

        </div>
    </div>
</div>
