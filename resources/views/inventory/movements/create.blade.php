<div class="modal fade" id="modal-create" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog {{ $this->isBulk() ? 'modal-xl' : 'modal-md' }} modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-dolly mr-2"></i>
                    Registrar Salida / Ajuste
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="store">
                <div class="modal-body">

                    <div class="form-group">
                        <label class="font-weight-bold">Motivo</label>
                        <select class="form-control" wire:model.live="type">
                            @foreach($types as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if($this->isBulk())
                        {{-- ============ SALIDA MASIVA POR CONSUMO ============ --}}
                        @php
                            $bulkItems = $this->bulkItems();
                            $summary = $this->bulkSummary();
                            $selectedIds = array_map('intval', $bulkSelected);
                        @endphp

                        <div class="row">
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Tipo de producto</label>
                                <select class="form-control" wire:model.live="bulkTypeFilter">
                                    <option value="">Todos</option>
                                    @foreach($itemTypes as $value => $label)
                                        <option value="{{ $value }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Proveedor</label>
                                <select class="form-control" wire:model.live="bulkSupplierFilter">
                                    <option value="">Todos</option>
                                    @foreach($suppliers as $supplier)
                                        <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 form-group">
                                <label class="font-weight-bold">Buscar</label>
                                <input type="text" class="form-control" placeholder="Nombre o código..."
                                       wire:model.live.debounce.300ms="bulkSearch">
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center mb-2">
                            <button type="button" class="btn btn-sm btn-outline-primary mr-2 mb-1" wire:click="selectAllVisible">
                                <i class="fas fa-check-square mr-1"></i> Marcar visibles
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary mr-2 mb-1" wire:click="deselectAllVisible">
                                <i class="far fa-square mr-1"></i> Desmarcar visibles
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-info mr-2 mb-1" wire:click="fillSelectedWithStock"
                                    title="Pone como cantidad todo el stock actual de los productos marcados">
                                <i class="fas fa-fill-drip mr-1"></i> Consumir todo el stock
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger mr-2 mb-1" wire:click="clearSelection">
                                <i class="fas fa-eraser mr-1"></i> Limpiar selección
                            </button>
                            <span class="ml-auto badge badge-primary p-2 mb-1">
                                {{ $summary['count'] }} seleccionado(s) · Costo estimado: ${{ number_format($summary['total'], 2) }}
                            </span>
                        </div>

                        @error('bulkSelected') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

                        <div class="table-responsive border rounded" style="max-height: 45vh; overflow-y: auto;">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="thead-light" style="position: sticky; top: 0; z-index: 1;">
                                    <tr>
                                        <th style="width: 40px;"></th>
                                        <th>Producto</th>
                                        <th>Tipo</th>
                                        <th class="text-right">Stock</th>
                                        <th class="text-right">Costo prom.</th>
                                        <th style="width: 170px;">Cantidad</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($bulkItems as $item)
                                        @php $isSelected = in_array($item->id, $selectedIds, true); @endphp
                                        <tr wire:key="bulk-item-{{ $item->id }}" class="{{ $isSelected ? 'table-primary' : '' }}">
                                            <td class="align-middle text-center">
                                                <input type="checkbox" value="{{ $item->id }}" wire:model.live="bulkSelected">
                                            </td>
                                            <td class="align-middle">
                                                {{ $item->name }}
                                                @if($item->code) <small class="text-muted">({{ $item->code }})</small> @endif
                                            </td>
                                            <td class="align-middle"><small>{{ $item->type_label }}</small></td>
                                            <td class="align-middle text-right {{ $item->stock <= 0 ? 'text-danger' : '' }}">
                                                {{ number_format($item->stock, 2) }} {{ $item->baseUnit->abbreviation ?? '' }}
                                            </td>
                                            <td class="align-middle text-right">${{ number_format($item->average_cost, 2) }}</td>
                                            <td class="align-middle">
                                                <input type="number" step="0.0001" min="0"
                                                       class="form-control form-control-sm @error('bulkQuantities.' . $item->id) is-invalid @enderror"
                                                       wire:model.blur="bulkQuantities.{{ $item->id }}">
                                                @error('bulkQuantities.' . $item->id) <span class="invalid-feedback">{{ $message }}</span> @enderror
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-3">No hay productos con estos filtros.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <small class="text-muted d-block mb-3">
                            La selección se conserva al cambiar los filtros, así puede combinar productos de distintos tipos o proveedores.
                            Al digitar una cantidad el producto se marca automáticamente.
                        </small>
                    @else
                        {{-- ============ SALIDA / AJUSTE INDIVIDUAL ============ --}}
                        <div class="form-group">
                            <label class="font-weight-bold">Producto</label>
                            <select class="form-control @error('inventory_item_id') is-invalid @enderror"
                                    wire:model.live="inventory_item_id">
                                <option value="">Seleccione...</option>
                                @foreach($items as $item)
                                    <option value="{{ $item->id }}">
                                        {{ $item->name }} (stock: {{ number_format($item->stock, 2) }} {{ $item->baseUnit->abbreviation ?? '' }})
                                    </option>
                                @endforeach
                            </select>
                            @error('inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        </div>

                        @if($type === 'adjustment')
                            <div class="form-group">
                                <label class="font-weight-bold">Dirección del ajuste</label>
                                <select class="form-control" wire:model.live="direction">
                                    <option value="decrease">Disminuir existencias</option>
                                    <option value="increase">Aumentar existencias</option>
                                </select>
                            </div>
                        @endif

                        <div class="row">
                            <div class="col-md-6">
                                <label class="font-weight-bold">Cantidad</label>
                                <input type="number" step="0.0001" min="0"
                                       class="form-control @error('quantity') is-invalid @enderror"
                                       wire:model.defer="quantity">
                                @error('quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                            </div>

                            @if($this->isIncrease())
                                <div class="col-md-6">
                                    <label class="font-weight-bold">Costo unitario</label>
                                    <input type="number" step="0.0001" min="0"
                                           class="form-control @error('unit_cost') is-invalid @enderror"
                                           wire:model.defer="unit_cost">
                                    @error('unit_cost') <span class="invalid-feedback">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="form-group">
                        <label class="font-weight-bold">
                            Nota (quién y por qué)
                            @if($this->isBulk()) <small class="text-muted">— se aplica a todos los productos seleccionados</small> @endif
                        </label>
                        <textarea class="form-control @error('reason_note') is-invalid @enderror"
                                  rows="2"
                                  wire:model.defer="reason_note"></textarea>
                        @error('reason_note') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="store">
                        @if($this->isBulk())
                            Registrar consumo ({{ $summary['count'] }})
                        @else
                            Guardar
                        @endif
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>
