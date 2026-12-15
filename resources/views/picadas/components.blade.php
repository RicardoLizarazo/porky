@php use App\Services\Picadas\PicadaComposer; @endphp
<div class="container-fluid">

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
            <h3 class="mb-2">Valor de los componentes
                @can('products.edit')
                    <button type="button" wire:click="create" class="btn btn-cef btn-cef-create" title="Crear">
                        <i class="fas fa-plus"></i>
                    </button>
                @endcan
            </h3>

            @can('products.edit')
                <button type="button" class="btn btn-outline-primary btn-sm" wire:click="loadSuggested"
                        wire:confirm="Se agregarán los componentes que falten, con el valor de la porción que se vende sola. Los ya configurados no cambian. ¿Continuar?">
                    <i class="fas fa-magic mr-1"></i> Cargar valores sugeridos
                </button>
            @endcan
        </div>

        <div class="card-body table-responsive">
            <p class="text-muted">
                El valor se define por una cantidad de referencia (ej. 280 g de rellena = $10.000). Con él se calcula
                la equivalencia al cambiar un componente por otro y el nuevo valor de la picada.
            </p>

            <table class="table table-sm table-hover">
                <thead>
                    <tr>
                        <th>Componente</th>
                        <th>Producto de inventario</th>
                        <th class="text-right">Referencia</th>
                        <th class="text-right">Valor</th>
                        <th class="text-right">Valor unitario</th>
                        <th class="text-right">Paso (+/−)</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($components as $component)
                        @php $unit = PicadaComposer::unitLabel($component->unit); @endphp
                        <tr wire:key="component-{{ $component->id }}" class="{{ $component->is_active ? '' : 'text-muted' }}">
                            <td><strong>{{ $component->name }}</strong></td>
                            <td>{{ $component->inventoryItem?->name }}</td>
                            <td class="text-right">{{ PicadaComposer::formatQuantity($component->reference_quantity, $unit) }}</td>
                            <td class="text-right">${{ number_format($component->reference_value, 0, ',', '.') }}</td>
                            <td class="text-right">${{ number_format($component->unit_value, 2, ',', '.') }} / {{ $unit }}</td>
                            <td class="text-right">{{ PicadaComposer::byValue($unit) ? PicadaComposer::formatMoney(PicadaComposer::VALUE_STEP) : PicadaComposer::formatQuantity($component->step, $unit) }}</td>
                            <td>
                                <span class="badge badge-{{ $component->is_active ? 'success' : 'secondary' }}">
                                    {{ $component->is_active ? 'Se puede cambiar' : 'Fijo: no se cambia' }}
                                </span>
                            </td>
                            <td class="text-right text-nowrap">
                                @can('products.edit')
                                    <button type="button" class="btn btn-cef btn-cef-edit" wire:click="edit({{ $component->id }})" title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-cef btn-secondary" wire:click="toggle({{ $component->id }})"
                                            title="{{ $component->is_active ? 'Dejar fijo (no se cambia)' : 'Permitir cambiarlo' }}">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted">
                                Aún no hay componentes. Usa "Cargar valores sugeridos" para empezar.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="mb-0">Revisión de picadas</h3></div>
        <div class="card-body table-responsive">
            <p class="text-muted">
                Compara el precio de cada picada con la suma de sus componentes. Una diferencia no impide venderla ni
                armarla, pero puede indicar un error en la ficha técnica o en un valor.
            </p>

            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Picada</th>
                        <th class="text-right">Precio</th>
                        <th class="text-right">Suma componentes</th>
                        <th class="text-right">Diferencia</th>
                        <th>Observación</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($picadas as $picada)
                        @php $diff = $picada['sum'] - $picada['price']; @endphp
                        <tr>
                            <td>{{ $picada['name'] }}</td>
                            <td class="text-right">${{ number_format($picada['price'], 0, ',', '.') }}</td>
                            <td class="text-right">${{ number_format($picada['sum'], 0, ',', '.') }}</td>
                            <td class="text-right {{ abs($diff) >= 1000 ? 'text-danger' : 'text-success' }}">
                                {{ $diff < 0 ? '−' : '' }}${{ number_format(abs($diff), 0, ',', '.') }}
                            </td>
                            <td>
                                @if(!$picada['has_recipe'])
                                    <span class="badge badge-danger">Sin ficha técnica: no se puede armar</span>
                                @elseif($picada['without_value'])
                                    <small class="d-block text-muted">No se puede cambiar ni quitar porque no tiene valor:</small>
                                    @foreach($picada['without_value'] as $itemId => $itemName)
                                        @can('products.edit')
                                            <button type="button" class="btn btn-sm btn-warning mb-1"
                                                    wire:click="configureItem({{ $itemId }})">
                                                <i class="fas fa-dollar-sign mr-1"></i>Configurar {{ $itemName }}
                                            </button>
                                        @else
                                            <span class="badge badge-warning">{{ $itemName }}</span>
                                        @endcan
                                    @endforeach
                                @endif
                                @if($picada['has_recipe'] && $picada['fixed'])
                                    <small class="d-block text-muted"><i class="fas fa-lock mr-1"></i>No se cambia: {{ $picada['fixed'] }}</small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($showForm)
        <div class="modal fade show" style="display:block;background:rgba(20,10,10,.55);" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" wire:submit.prevent="save">
                    <div class="modal-header">
                        <h4 class="modal-title">{{ $component_id ? 'Editar' : 'Nuevo' }} componente</h4>
                        <button type="button" class="close" wire:click="closeForm"><span>&times;</span></button>
                    </div>

                    <div class="modal-body">
                        <div class="form-group">
                            <label>Producto de inventario</label>
                            <select class="form-control @error('inventory_item_id') is-invalid @enderror"
                                    wire:model.live="inventory_item_id" @disabled($component_id)>
                                <option value="">Seleccione...</option>
                                @foreach($inventoryItems as $id => $itemName)
                                    <option value="{{ $id }}">{{ $itemName }}</option>
                                @endforeach
                            </select>
                            @error('inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="form-group">
                            <label>Nombre que ven el mesero y la cocina</label>
                            <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name">
                            @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="form-row">
                            <div class="form-group col-4">
                                <label>Cantidad</label>
                                <input type="number" step="any" min="0" class="form-control @error('reference_quantity') is-invalid @enderror" wire:model="reference_quantity">
                                @error('reference_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                            <div class="form-group col-4">
                                <label>Unidad</label>
                                <select class="form-control @error('unit_id') is-invalid @enderror" wire:model="unit_id">
                                    <option value="">...</option>
                                    @foreach($unitOptions as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                                    @endforeach
                                </select>
                                @error('unit_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                            <div class="form-group col-4">
                                <label>Vale ($)</label>
                                <input type="number" step="any" min="0" class="form-control @error('reference_value') is-invalid @enderror" wire:model="reference_value">
                                @error('reference_value') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Porción que se cambia por separado <small class="text-muted">(opcional)</small></label>
                            <input type="number" step="any" min="0" placeholder="Ej: 280"
                                   class="form-control @error('portion_quantity') is-invalid @enderror" wire:model="portion_quantity">
                            <small class="text-muted">
                                En la misma unidad. Ej: rellena 280 g; si la picada trae 560 g, el mesero puede cambiar una porción
                                y dejar la otra. Vacío: lo que va por unidades se separa de a una y lo que va por peso no se separa.
                            </small>
                            @error('portion_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        <div class="form-row">
                            <div class="form-group col-6">
                                <label>Paso de los botones + y −</label>
                                <input type="number" step="any" min="0" class="form-control @error('step') is-invalid @enderror" wire:model="step">
                                <small class="text-muted">Sólo aplica a unidades: 1, o 0.5 si se sirve por mitades. Lo que va por peso cambia de a $1.000.</small>
                                @error('step') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>
                            <div class="form-group col-6">
                                <label class="d-block">En el armador</label>
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="component_active" wire:model="is_active">
                                    <label class="custom-control-label" for="component_active">Se puede cambiar</label>
                                </div>
                                <small class="text-muted">Apagado: va fijo en la picada, no se quita ni se ofrece como reemplazo. Su valor sí cuenta.</small>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-cef btn-cef-cancel" wire:click="closeForm">Cancelar</button>
                        <button type="submit" class="btn btn-cef btn-cef-create">Guardar</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('picada-component-saved', (event) => {
            Swal.fire({ icon: 'success', title: 'Listo', text: event.message });
        });
    });
</script>
@endpush
