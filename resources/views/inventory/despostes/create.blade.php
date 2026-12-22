<div class="modal fade" id="modal-create" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-drumstick-bite mr-2"></i>
                    Registrar Desposte
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="store">
                <div class="modal-body">

                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Producto que entró completo</label>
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

                        <div class="col-md-2">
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

                        <div class="col-md-3">
                            <label class="font-weight-bold">Cantidad despostada</label>
                            <input type="number" step="0.0001" min="0"
                                   class="form-control @error('source_quantity') is-invalid @enderror"
                                   wire:model.live.debounce.400ms="source_quantity">
                            @error('source_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            @if($sourceItem && $source_unit_id && $source_quantity)
                                <small class="text-info d-block">
                                    ≈ {{ number_format($this->toBaseQuantity($source_inventory_item_id, $items, $source_unit_id, $source_quantity), 2) }} {{ $sourceItem->baseUnit->abbreviation ?? '' }}
                                    @if((float) $this->toBaseQuantity($source_inventory_item_id, $items, $source_unit_id, $source_quantity) > (float) $sourceItem->stock)
                                        <span class="text-danger d-block">⚠ más de lo que hay en stock — revisa si no venía arrastrando saldo negativo de antes</span>
                                    @endif
                                </small>
                            @endif
                        </div>

                        <div class="col-md-3">
                            <label class="font-weight-bold">Fecha</label>
                            <input type="date"
                                   class="form-control @error('event_date') is-invalid @enderror"
                                   wire:model.defer="event_date">
                            @error('event_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    @if(count($purchaseOptions) > 0)
                        <div class="form-group mt-2">
                            <label class="font-weight-bold">Compra de origen (opcional, para comparar proveedores)</label>
                            <select class="form-control" wire:model.defer="purchase_id">
                                <option value="">Sin especificar</option>
                                @foreach($purchaseOptions as $purchase)
                                    <option value="{{ $purchase->id }}">
                                        {{ $purchase->supplier->name }} — Factura {{ $purchase->invoice_number }} ({{ $purchase->purchase_date->format('d/m/Y') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="form-group mt-2">
                        <label class="font-weight-bold">Notas</label>
                        <textarea class="form-control" rows="2" wire:model.defer="notes"></textarea>
                    </div>

                    @include('inventory.despostes._outputs')

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>

        </div>
    </div>
</div>
