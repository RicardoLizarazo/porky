<div class="modal fade" id="modal-batch-recipe" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-flask mr-2"></i>
                    Ficha de producción — {{ $batchProductName }}
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <div class="modal-body">

                <small class="text-muted d-block mb-3">
                    Insumos que lleva 1 unidad de este producto (ej. 1 Longaniza = 72g grasa de carne + 36g
                    grasa de cerdo + 12g tripa). Al registrar una tanda, el sistema multiplica esto por la
                    cantidad producida y descuenta los insumos automáticamente.
                </small>

                @forelse($batchRows as $i => $row)
                    <div class="row mb-2 align-items-center" wire:key="batch-row-{{ $batchProductId }}-{{ $i }}">
                        <div class="col-md-5">
                            <select class="form-control form-control-sm @error('batchRows.'.$i.'.ingredient_inventory_item_id') is-invalid @enderror"
                                    wire:model.live="batchRows.{{ $i }}.ingredient_inventory_item_id">
                                <option value="">Seleccione insumo...</option>
                                @foreach($batchInventoryItems as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <select class="form-control form-control-sm @error('batchRows.'.$i.'.unit_id') is-invalid @enderror"
                                    wire:model.defer="batchRows.{{ $i }}.unit_id">
                                <option value="">Unidad...</option>
                                @foreach($this->unitOptionsForBatchIngredient($row['ingredient_inventory_item_id']) as $unit)
                                    <option value="{{ $unit['id'] }}">{{ $unit['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.0001" min="0"
                                   class="form-control form-control-sm @error('batchRows.'.$i.'.quantity') is-invalid @enderror"
                                   placeholder="Cantidad por unidad"
                                   wire:model.live.debounce.400ms="batchRows.{{ $i }}.quantity">
                        </div>
                        <div class="col-md-1">
                            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeBatchRow({{ $i }})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                @empty
                    <p class="text-muted mb-2">
                        Este producto todavía no tiene ficha de producción cargada.
                    </p>
                @endforelse

                <button type="button"
                        class="btn btn-outline-primary btn-sm mt-2"
                        wire:click="addBatchRow">
                    <i class="fas fa-plus mr-1"></i> Agregar insumo
                </button>

                @if(!empty($batchRows))
                    <div class="text-right mt-3">
                        <strong>Costo por unidad producida: ${{ number_format($batchCostPreview, 2) }}</strong>
                    </div>
                @endif

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-cef btn-cef-cancel" data-dismiss="modal">
                    Cancelar
                </button>

                <button type="button" class="btn btn-cef btn-cef-create" wire:click="saveBatchRecipe">
                    Guardar
                </button>
            </div>

        </div>
    </div>
</div>
