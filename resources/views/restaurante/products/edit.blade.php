<div class="modal fade" id="modal-edit" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            {{-- HEADER --}}
            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-box mr-2"></i>
                    Editar Producto
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="update">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="form-group">
                                <label class="font-weight-bold mb-2">
                                    <i class="fas fa-image mr-1"></i> Imagen del producto
                                </label>
                                
                                {{-- Contenedor de imagen --}}
                                <div class="card">
                                    <div class="card-body text-center">
                                        {{-- Preview de imagen --}}
                                        @if ($image)
                                            <div class="d-flex justify-content-center">
                                                <img src="{{ $image->temporaryUrl() }}"
                                                    class="img-fluid rounded"
                                                    style="max-height: 200px; width: auto; object-fit: contain;">
                                            </div>
                                            <div class="text-muted small mt-2">Nueva imagen</div>
                                        @elseif ($image_preview)
                                            <div class="d-flex justify-content-center">
                                                <img src="{{ $image_preview }}"
                                                    class="img-fluid rounded"
                                                    style="max-height: 200px; width: auto; object-fit: contain;"
                                                    onerror="this.src='{{ asset('images/no-image.png') }}'">
                                            </div>
                                            <div class="text-muted small mt-2">Imagen actual</div>
                                        @else
                                            <div class="py-4">
                                                <i class="fas fa-camera fa-3x text-muted mb-2"></i>
                                                <p class="text-muted mb-0">No hay imagen seleccionada</p>
                                            </div>
                                        @endif
                                        
                                        {{-- Botón de carga --}}
                                        <div class="mt-3">
                                            <label class="btn btn-outline-primary btn-sm mb-0">
                                                <i class="fas fa-upload mr-1"></i>
                                                {{ $image ? 'Cambiar imagen' : 'Seleccionar imagen' }}
                                                <input type="file"
                                                    class="d-none"
                                                    wire:model="image"
                                                    accept="image/*">
                                            </label>
                                        </div>
                                        
                                        {{-- Loading indicator --}}
                                        <div wire:loading wire:target="image" class="mt-2">
                                            <div class="spinner-border spinner-border-sm text-primary" role="status">
                                                <span class="sr-only">Cargando...</span>
                                            </div>
                                            <span class="text-muted small ml-2">Subiendo imagen...</span>
                                        </div>
                                        
                                        {{-- Error message --}}
                                        @error('image')
                                            <div class="text-danger small mt-2">
                                                <i class="fas fa-exclamation-circle mr-1"></i> {{ $message }}
                                            </div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                        {{-- NOMBRE --}}
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="font-weight-bold">Nombre</label>
                                <input type="text"
                                       class="form-control @error('name') is-invalid @enderror"
                                       wire:model.defer="name">
                                @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- CÓDIGO --}}
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="font-weight-bold">Código</label>
                                <input type="text"
                                       class="form-control"
                                       wire:model.defer="code">
                            </div>
                        </div>

                        {{-- CATEGORÍA --}}
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="font-weight-bold">Categoría</label>
                                <select class="form-control @error('category_id') is-invalid @enderror"
                                        wire:model.defer="category_id">
                                    <option value="">Seleccione</option>
                                    @foreach($categories as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                                @error('category_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                        </div>

<div class="col-md-6">
                            <div class="form-group">
                                <label>
                                    Estación(es) de cocina
                                </label>

                                <div class="border rounded p-2 @error('kitchen_station_ids') is-invalid @enderror">

                                    @forelse($kitchenStations as $id => $station)
                                        <div class="custom-control custom-checkbox">
                                            <input type="checkbox"
                                                   class="custom-control-input"
                                                   id="station_edit_{{ $id }}"
                                                   value="{{ $id }}"
                                                   wire:model.defer="kitchen_station_ids">
                                            <label class="custom-control-label" for="station_edit_{{ $id }}">
                                                {{ $station }}
                                            </label>
                                        </div>
                                    @empty
                                        <span class="text-muted small">No hay estaciones configuradas</span>
                                    @endforelse

                                </div>

                                <small class="text-muted">
                                    Un producto puede pertenecer a varias estaciones (ej. una picada que va a
                                    Parrilla y a Picadas). Sin ninguna marcada, no aparecerá en el monitor de cocina.
                                </small>

                                @error('kitchen_station_ids')
                                    <span class="invalid-feedback d-block">
                                        {{ $message }}
                                    </span>
                                @enderror
                            </div>
                        </div>

                        {{-- PRECIO --}}
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="font-weight-bold">Precio</label>
                                <input type="number" step="0.01"
                                       class="form-control @error('price') is-invalid @enderror"
                                       wire:model.defer="price">
                                @error('price') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        {{-- EMPAQUE --}}
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="font-weight-bold">Costo de empaque</label>
                                <input type="number" step="0.01"
                                       class="form-control"
                                       wire:model.defer="packaging_cost">
                            </div>
                        </div>

                        {{-- DESCRIPCIÓN --}}
                        <div class="col-md-12">
                            <div class="form-group">
                                <label class="font-weight-bold">Descripción</label>
                                <textarea class="form-control"
                                          rows="3"
                                          wire:model.defer="description"></textarea>
                            </div>
                        </div>

                        {{-- INVENTARIO --}}
                        <div class="col-md-12">
                            <div class="form-group">
                                <label class="font-weight-bold">Producto de inventario vinculado</label>
                                <select class="form-control @error('inventory_item_id') is-invalid @enderror"
                                        wire:model.defer="inventory_item_id">
                                    <option value="">Ninguno (no descuenta inventario al vender)</option>
                                    @foreach($inventoryItems as $id => $name)
                                        <option value="{{ $id }}">{{ $name }}</option>
                                    @endforeach
                                </select>
                                <small class="form-text text-muted">
                                    Sólo para productos que se venden sin preparar (cerveza, gaseosa, arepa). Al vender este producto se descuenta automáticamente 1 unidad del inventario.
                                </small>
                                @error('inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                        </div>
                    </div>

                    <hr>

                    {{-- SWITCHES --}}
                    <div class="row">
                    
                        <div class="col-md-4">
                            <div class="custom-control custom-switch">
                                <input type="checkbox"
                                       class="custom-control-input"
                                       id="visible_create"
                                       wire:model.defer="is_visible">
                                <label class="custom-control-label" for="visible_create">
                                    Visible al público
                                </label>
                            </div>
                        </div>
                    
                        <div class="col-md-4">
                            <div class="custom-control custom-switch">
                                <input type="checkbox"
                                       class="custom-control-input"
                                       id="active_create"
                                       wire:model.defer="is_active">
                                <label class="custom-control-label" for="active_create">
                                    Activo
                                </label>
                            </div>
                        </div>
                    
                        <div class="col-md-4">
                            <div class="custom-control custom-switch">
                                <input type="checkbox"
                                       class="custom-control-input"
                                       id="manual_price_create"
                                       wire:model.defer="allow_manual_price">
                                <label class="custom-control-label" for="manual_price_create">
                                    Permitir cambiar precio
                                </label>
                                <small class="form-text text-muted">
                                    Se podrá modificar el precio al agregar este producto al pedido.
                                </small>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <div class="custom-control custom-switch">
                                <input type="checkbox"
                                       class="custom-control-input"
                                       id="is_picada_edit"
                                       wire:model.defer="is_picada">
                                <label class="custom-control-label" for="is_picada_edit">
                                    Se puede armar (picada)
                                </label>
                                <small class="form-text text-muted">
                                    Al tomar el pedido se podrá cambiar su contenido. Requiere ficha técnica.
                                </small>
                            </div>
                        </div>
                    
                    </div>

                </div>

                {{-- FOOTER --}}
                <div class="modal-footer">
                    <button type="button" class="btn btn-cef btn-cef-cancel" data-dismiss="modal">
                        Cancelar
                    </button>

                    <button type="submit" class="btn btn-cef btn-cef-create">
                        Editar Producto
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>