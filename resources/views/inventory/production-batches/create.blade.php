<div class="modal fade" id="modal-create" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-industry mr-2"></i>
                    Registrar Tanda de Producción
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="store">
                <div class="modal-body">

                    @if($outputItems->isEmpty())
                        <div class="alert alert-warning">
                            No hay productos "Preparado interno" con ficha de producción cargada. Ve a
                            "Productos de Inventario", crea el producto (ej. Longaniza) y agrégale su
                            ficha desde el botón <i class="fas fa-flask"></i>.
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-md-4">
                            <label class="font-weight-bold">Producto a producir</label>
                            <select class="form-control @error('output_inventory_item_id') is-invalid @enderror"
                                    wire:model.live="output_inventory_item_id">
                                <option value="">Seleccione...</option>
                                @foreach($outputItems as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }} (stock: {{ number_format($item->stock, 2) }} {{ $item->baseUnit->abbreviation ?? '' }})</option>
                                @endforeach
                            </select>
                            @error('output_inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="col-md-2">
                            <label class="font-weight-bold">Unidad</label>
                            <select class="form-control @error('quantity_produced_unit_id') is-invalid @enderror"
                                    wire:model.live="quantity_produced_unit_id">
                                <option value="">Unidad...</option>
                                @foreach($this->unitOptionsFor($output_inventory_item_id, $outputItems) as $unit)
                                    <option value="{{ $unit['id'] }}">{{ $unit['label'] }}</option>
                                @endforeach
                            </select>
                            @error('quantity_produced_unit_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="col-md-3">
                            <label class="font-weight-bold">Cantidad a producir</label>
                            <input type="number" step="0.0001" min="0"
                                   class="form-control @error('quantity_produced') is-invalid @enderror"
                                   wire:model.live.debounce.400ms="quantity_produced">
                            @error('quantity_produced') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            @if($outputItem && $quantity_produced_unit_id && $quantity_produced)
                                <small class="text-info d-block">
                                    ≈ {{ number_format($this->toBaseQuantity($output_inventory_item_id, $outputItems, $quantity_produced_unit_id, $quantity_produced), 2) }} {{ $outputItem->baseUnit->abbreviation ?? '' }}
                                </small>
                            @endif
                        </div>

                        <div class="col-md-3">
                            <label class="font-weight-bold">Fecha</label>
                            <input type="date"
                                   class="form-control @error('batch_date') is-invalid @enderror"
                                   wire:model.defer="batch_date">
                            @error('batch_date') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="form-group mt-2">
                        <label class="font-weight-bold">Notas</label>
                        <textarea class="form-control" rows="2" wire:model.defer="notes"></textarea>
                    </div>

                    @if(!empty($preview))
                        <hr>
                        <h5>Consumo de insumos</h5>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Insumo</th>
                                        <th>Se consume</th>
                                        <th>Disponible</th>
                                        <th>Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($preview as $line)
                                        <tr>
                                            <td>{{ $line['name'] }}</td>
                                            <td>{{ number_format($line['quantity_consumed'], 2) }}</td>
                                            <td class="{{ $line['stock_available'] < $line['quantity_consumed'] ? 'text-danger font-weight-bold' : '' }}">
                                                {{ number_format($line['stock_available'], 2) }}
                                            </td>
                                            <td>${{ number_format($line['subtotal'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if(collect($preview)->contains(fn($l) => $l['stock_available'] < $l['quantity_consumed']))
                            <div class="alert alert-warning">
                                ⚠ Algún insumo no tiene suficiente stock disponible. Se puede registrar igual
                                (el stock quedará en negativo como aviso de que hay que comprar), la producción
                                nunca se bloquea.
                            </div>
                        @endif

                        <div class="text-right mt-2">
                            <strong>Costo total: ${{ number_format($totalCost, 2) }}</strong>
                            @if($quantity_produced && $quantity_produced_unit_id && $outputItem)
                                @php($qtyProducedBase = $this->toBaseQuantity($output_inventory_item_id, $outputItems, $quantity_produced_unit_id, $quantity_produced))
                                <br>
                                <span class="text-muted">
                                    Costo por {{ $outputItem->baseUnit->abbreviation ?? 'unidad' }}: ${{ $qtyProducedBase > 0 ? number_format($totalCost / $qtyProducedBase, 2) : '0.00' }}
                                </span>
                            @endif
                        </div>
                    @endif

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>

        </div>
    </div>
</div>
