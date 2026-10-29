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
                        <div class="col-md-5">
                            <label class="font-weight-bold">Producto que se alistó</label>
                            <select class="form-control @error('source_inventory_item_id') is-invalid @enderror"
                                    wire:model.live="source_inventory_item_id">
                                <option value="">Seleccione...</option>
                                @foreach($items as $item)
                                    <option value="{{ $item->id }}">
                                        {{ $item->name }} (stock: {{ number_format($item->stock, 2) }} {{ $item->baseUnit->abbreviation ?? '' }} — costo actual: ${{ number_format($item->average_cost, 2) }}/{{ $item->baseUnit->abbreviation ?? '' }})
                                    </option>
                                @endforeach
                            </select>
                            @error('source_inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror

                            @if($sourceItem)
                                <small class="d-block mt-1">
                                    <strong>Stock disponible:</strong> {{ number_format($sourceItem->stock, 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }}
                                </small>
                            @endif
                        </div>

                        <div class="col-md-3">
                            <label class="font-weight-bold">Unidad</label>
                            <select class="form-control @error('source_unit_id') is-invalid @enderror"
                                    wire:model.live="source_unit_id">
                                <option value="">Unidad...</option>
                                @foreach($this->unitOptionsFor($source_inventory_item_id, $items) as $unit)
                                    <option value="{{ $unit['id'] }}">{{ $unit['label'] }}</option>
                                @endforeach
                            </select>
                            @error('source_unit_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="col-md-4">
                            <label class="font-weight-bold">Cantidad procesada</label>
                            <input type="number" step="0.0001" min="0"
                                   class="form-control @error('source_quantity') is-invalid @enderror"
                                   wire:model.live.debounce.400ms="source_quantity">
                            @error('source_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            @if($sourceItem && $source_unit_id && $source_quantity)
                                <small class="text-info d-block">
                                    ≈ {{ number_format($this->toBaseQuantity($source_inventory_item_id, $items, $source_unit_id, $source_quantity), 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }}
                                    @if((float) $this->toBaseQuantity($source_inventory_item_id, $items, $source_unit_id, $source_quantity) > (float) $sourceItem->stock)
                                        <span class="text-danger d-block">⚠ más de lo que hay en stock</span>
                                    @endif
                                </small>
                            @endif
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
                            <label class="font-weight-bold">% aprovechable</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0.01" max="100"
                                       class="form-control @error('output_percent') is-invalid @enderror"
                                       placeholder="Ej: 80"
                                       wire:model.live.debounce.400ms="output_percent">
                                <div class="input-group-append">
                                    <span class="input-group-text">%</span>
                                </div>
                                @error('output_percent') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                            <small class="text-muted">Qué porcentaje de lo procesado quedó aprovechable (no hace falta pesarlo exacto).</small>
                        </div>
                    </div>

                    @if($sourceItem && $source_unit_id && $source_quantity && $output_percent)
                        <div class="alert alert-info mt-3">
                            <strong>Equivale a:</strong> {{ number_format($outputQuantity, 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }} aprovechables
                            de {{ number_format($this->toBaseQuantity($source_inventory_item_id, $items, $source_unit_id, $source_quantity), 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }} procesados
                            &nbsp;|&nbsp;
                            <strong>Merma:</strong> {{ number_format(100 - $output_percent, 2) }}% ({{ number_format($wasteQuantity, 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }})
                            <br>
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
