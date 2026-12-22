{{-- Piezas que salieron del desposte --}}
<hr>
<h5>Piezas resultantes</h5>
<small class="text-muted d-block mb-2">
    No se pide peso ni medidas de corte — sólo cuántas piezas de cada tipo salieron, y qué valor relativo
    le das a cada una (para repartir el costo; puede ser el precio al que normalmente la vendes).
</small>

<div class="table-responsive">
    <table class="table table-sm">
        <thead>
            <tr>
                <th style="min-width:180px;">Pieza</th>
                <th style="min-width:130px;">Unidad</th>
                <th style="width:110px;">Cantidad</th>
                <th style="width:140px;">Valor asignado</th>
                <th style="width:120px;">Costo resultante</th>
                <th style="width:40px;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach($outputs as $index => $row)
                <tr wire:key="desposte-output-{{ $index }}">
                    <td>
                        <select class="form-control form-control-sm @error('outputs.'.$index.'.output_inventory_item_id') is-invalid @enderror"
                                wire:model.live="outputs.{{ $index }}.output_inventory_item_id">
                            <option value="">Seleccione...</option>
                            @foreach($items as $item)
                                <option value="{{ $item->id }}">{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <select class="form-control form-control-sm @error('outputs.'.$index.'.unit_id') is-invalid @enderror"
                                wire:model.live="outputs.{{ $index }}.unit_id">
                            <option value="">Unidad...</option>
                            @foreach($this->unitOptionsFor($row['output_inventory_item_id'] ?? null, $items) as $unit)
                                <option value="{{ $unit['id'] }}">{{ $unit['label'] }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <input type="number" step="0.0001" min="0"
                               class="form-control form-control-sm @error('outputs.'.$index.'.quantity') is-invalid @enderror"
                               wire:model.live.debounce.400ms="outputs.{{ $index }}.quantity">
                    </td>
                    <td>
                        <input type="number" step="0.0001" min="0"
                               class="form-control form-control-sm @error('outputs.'.$index.'.assigned_value') is-invalid @enderror"
                               wire:model.live.debounce.400ms="outputs.{{ $index }}.assigned_value">
                    </td>
                    <td class="align-middle">
                        ${{ number_format($this->outputCost($index), 2) }}
                    </td>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeOutput({{ $index }})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<button type="button" class="btn btn-outline-primary btn-sm" wire:click="addOutput">
    + Agregar pieza
</button>

@if($sourceItem && $source_quantity)
    <div class="alert {{ $belowPaidValue ? 'alert-warning' : 'alert-info' }} mt-3">
        <strong>Costo total a repartir:</strong> ${{ number_format($totalCost, 2) }}
        @if($weightTotal > 0)
            &nbsp;|&nbsp;
            <strong>Valor asignado a las piezas:</strong> ${{ number_format($assignedValueTotal, 2) }}
        @endif
        @if($belowPaidValue)
            <br><span class="text-danger">⚠ El valor de las piezas quedó por debajo de lo pagado — esta compra no rindió bien.</span>
        @endif
    </div>
@endif
