<div class="modal fade" id="modal-batch-merma" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-recycle mr-2"></i>
                    Registrar merma de varios productos
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="storeBatchMerma">
                <div class="modal-body">

                    <small class="text-muted d-block mb-3">
                        Un registro de merma independiente por cada producto — se pueden anular por separado más
                        adelante. La cantidad procesada viene precargada de lo que entró en esta compra; ajústala
                        si vas a mermar solo una parte.
                    </small>

                    <div class="form-group" style="max-width:220px;">
                        <label class="font-weight-bold">Fecha (para todos)</label>
                        <input type="date" class="form-control @error('mermaDate') is-invalid @enderror" wire:model.defer="mermaDate">
                        @error('mermaDate') <span class="invalid-feedback">{{ $message }}</span> @enderror
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th style="min-width:160px;">Producto</th>
                                    <th style="min-width:130px;">Unidad</th>
                                    <th style="width:120px;">Cantidad procesada</th>
                                    <th style="min-width:180px;">Producto resultante</th>
                                    <th style="width:110px;">% aprovechable</th>
                                    <th style="min-width:150px;">Motivo</th>
                                    <th style="min-width:140px;">Notas</th>
                                    <th style="width:160px;">Resultado</th>
                                    <th style="width:40px;"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($mermaRows as $index => $row)
                                    <tr wire:key="merma-batch-row-{{ $index }}">
                                        <td class="align-middle">{{ $row['source_item_name'] }}</td>
                                        <td>
                                            <select class="form-control form-control-sm @error('mermaRows.'.$index.'.source_unit_id') is-invalid @enderror"
                                                    wire:model.live="mermaRows.{{ $index }}.source_unit_id">
                                                <option value="">Unidad...</option>
                                                @foreach($this->unitOptionsFor($row['source_inventory_item_id'], $allItems) as $unit)
                                                    <option value="{{ $unit['id'] }}">{{ $unit['label'] }}</option>
                                                @endforeach
                                            </select>
                                            @error('mermaRows.'.$index.'.source_unit_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                                        </td>
                                        <td>
                                            <input type="number" step="0.0001" min="0"
                                                   class="form-control form-control-sm @error('mermaRows.'.$index.'.source_quantity') is-invalid @enderror"
                                                   wire:model.live.debounce.400ms="mermaRows.{{ $index }}.source_quantity">
                                            @error('mermaRows.'.$index.'.source_quantity') <span class="invalid-feedback">{{ $message }}</span> @enderror
                                        </td>
                                        <td>
                                            <select class="form-control form-control-sm @error('mermaRows.'.$index.'.output_inventory_item_id') is-invalid @enderror"
                                                    wire:model.defer="mermaRows.{{ $index }}.output_inventory_item_id">
                                                @foreach($allItems as $item)
                                                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('mermaRows.'.$index.'.output_inventory_item_id') <span class="invalid-feedback">{{ $message }}</span> @enderror
                                        </td>
                                        <td>
                                            <div class="input-group input-group-sm">
                                                <input type="number" step="0.01" min="0.01" max="100"
                                                       class="form-control @error('mermaRows.'.$index.'.output_percent') is-invalid @enderror"
                                                       placeholder="Ej: 80"
                                                       wire:model.live.debounce.400ms="mermaRows.{{ $index }}.output_percent">
                                                <div class="input-group-append">
                                                    <span class="input-group-text">%</span>
                                                </div>
                                            </div>
                                            @error('mermaRows.'.$index.'.output_percent') <span class="invalid-feedback">{{ $message }}</span> @enderror
                                        </td>
                                        <td>
                                            <select class="form-control form-control-sm" wire:model.defer="mermaRows.{{ $index }}.reason">
                                                @foreach(\App\Models\InventoryTransformation::$reasons as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm" wire:model.defer="mermaRows.{{ $index }}.notes">
                                        </td>
                                        <td class="align-middle">
                                            @if($row['output_percent'])
                                                <small>
                                                    ≈ {{ number_format($this->mermaRowOutputQuantity($index), 2) }} {{ $row['source_unit_abbr'] }} aprov.
                                                    <br>${{ number_format($this->mermaRowRecoveredCost($index), 2) }}/u
                                                </small>
                                            @endif
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeMermaRow({{ $index }})">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar mermas</button>
                </div>
            </form>

        </div>
    </div>
</div>
