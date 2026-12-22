<div class="modal fade" id="modal-recipe" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            {{-- HEADER --}}
            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-clipboard-list mr-2"></i>
                    Ficha técnica — {{ $recipeProductName }}
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <div class="modal-body">

                @if($recipeProductHasInventoryLink)
                    <div class="alert alert-warning">
                        Este producto ya está vinculado a un producto de inventario de reventa
                        (en "Editar"). Mientras eso esté configurado, la ficha técnica de aquí
                        <strong>no se usará</strong> al vender.
                    </div>
                @endif

                <small class="text-muted d-block mb-3">
                    Ingredientes que lleva una unidad de este plato. Al vender se descuenta
                    automáticamente cada uno; al anular la venta, se devuelve solo.
                </small>

                @forelse($recipeRows as $i => $row)
                    <div class="row mb-2 align-items-center" wire:key="recipe-{{ $recipeProductId }}-{{ $i }}">
                        <div class="col-md-5">
                            <select class="form-control form-control-sm @error('recipeRows.'.$i.'.inventory_item_id') is-invalid @enderror"
                                    wire:model.live="recipeRows.{{ $i }}.inventory_item_id">
                                <option value="">Seleccione ingrediente...</option>
                                @foreach($recipeInventoryItems as $item)
                                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                                @endforeach
                            </select>
                            @error('recipeRows.'.$i.'.inventory_item_id')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                        <div class="col-md-3">
                            <select class="form-control form-control-sm @error('recipeRows.'.$i.'.unit_id') is-invalid @enderror"
                                    wire:model.defer="recipeRows.{{ $i }}.unit_id">
                                <option value="">Unidad...</option>
                                @foreach($this->unitOptionsForRecipeItem($row['inventory_item_id']) as $unit)
                                    <option value="{{ $unit['id'] }}">{{ $unit['label'] }}</option>
                                @endforeach
                            </select>
                            @error('recipeRows.'.$i.'.unit_id')
                                <small class="text-danger">{{ $message }}</small>
                            @enderror
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.0001" min="0"
                                   class="form-control form-control-sm @error('recipeRows.'.$i.'.quantity') is-invalid @enderror"
                                   placeholder="Cantidad"
                                   wire:model.live.debounce.400ms="recipeRows.{{ $i }}.quantity">
                        </div>
                        <div class="col-md-1">
                            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeRecipeRow({{ $i }})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                @empty
                    <p class="text-muted mb-2">
                        Este producto todavía no tiene ficha técnica cargada.
                    </p>
                @endforelse

                <button type="button"
                        class="btn btn-outline-primary btn-sm mt-2"
                        wire:click="addRecipeRow">
                    <i class="fas fa-plus mr-1"></i> Agregar ingrediente
                </button>

                @if(!empty($recipeRows))
                    <div class="text-right mt-3">
                        <strong>Costo de la receta: ${{ number_format($recipeCostPreview, 2) }}</strong>
                    </div>
                @endif

            </div>

            {{-- FOOTER --}}
            <div class="modal-footer">
                <button type="button" class="btn btn-cef btn-cef-cancel" data-dismiss="modal">
                    Cancelar
                </button>

                <button type="button" class="btn btn-cef btn-cef-create" wire:click="saveRecipe">
                    Guardar
                </button>
            </div>

        </div>
    </div>
</div>
