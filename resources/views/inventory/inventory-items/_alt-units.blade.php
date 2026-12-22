{{-- Unidades alternas de compra/manejo --}}
<hr>
<h5>Unidades alternas</h5>
<p class="text-muted small">
    La <strong>unidad base</strong> debe ser la más pequeña en la que consumes o cuentas el producto
    (ej. Gramo, Mililitro, Kilogramo) — no necesariamente en la que lo compras.
    Aquí indicas en qué otras unidades también se puede comprar/manejar y
    <strong>cuántas unidades base trae 1 de esa unidad alterna</strong>.
    Ej: si la base es Libra y compras por Bulto, y 1 bulto trae 100 libras, la alterna es
    <strong>Bulto</strong> con factor <strong>100</strong> (nunca al revés).
</p>

@foreach($altUnits as $index => $row)
    @php
        $altUnitModel = $units->firstWhere('id', (int) ($row['unit_id'] ?? 0));
        $baseUnitModel = $units->firstWhere('id', (int) $base_unit_id);
    @endphp
    <div class="row mb-2 align-items-center">
        <div class="col-md-5">
            <select class="form-control form-control-sm" wire:model.live="altUnits.{{ $index }}.unit_id">
                <option value="">Seleccione unidad...</option>
                @foreach($units as $unit)
                    @if($unit->id != $base_unit_id)
                        <option value="{{ $unit->id }}">{{ $unit->name }} ({{ $unit->abbreviation }})</option>
                    @endif
                @endforeach
            </select>
        </div>
        <div class="col-md-5">
            <div class="input-group input-group-sm">
                <input type="number" step="0.0001" min="0"
                       class="form-control"
                       placeholder="Equivale a X unidades base"
                       wire:model.live.debounce.400ms="altUnits.{{ $index }}.factor_to_base">
            </div>
            @if($altUnitModel && $baseUnitModel && ($row['factor_to_base'] ?? '') !== '')
                <small class="form-text text-info">
                    1 {{ $altUnitModel->name }} = {{ $row['factor_to_base'] }} {{ $baseUnitModel->name }}
                    <span class="text-muted">— revisa que esto tenga sentido en la práctica.</span>
                </small>
            @endif
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeAltUnit({{ $index }})">
                <i class="fas fa-trash"></i>
            </button>
        </div>
    </div>
@endforeach

<button type="button" class="btn btn-outline-primary btn-sm" wire:click="addAltUnit">
    + Agregar unidad alterna
</button>
