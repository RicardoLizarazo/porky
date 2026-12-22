<div class="modal fade" id="modal-view" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-recycle mr-2"></i>
                    Merma / Alistamiento #{{ $viewing->id ?? '' }}
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            @if($viewing)
                @php($detail = $viewing->details->first())
                <div class="modal-body">

                    @if($viewing->status === 'voided')
                        <div class="alert alert-secondary">
                            <strong>Esta transformación fue anulada</strong>
                            el {{ optional($viewing->voided_at)->format('d/m/Y H:i') }}
                            por {{ $viewing->voidedBy->name ?? '-' }}.
                            @if($viewing->void_reason)
                                <br>Motivo: {{ $viewing->void_reason }}
                            @endif
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-md-6">
                            <label class="font-weight-bold d-block">Producto que se alistó</label>
                            {{ $viewing->sourceItem->name ?? '-' }}
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Cantidad procesada</label>
                            {{ number_format($viewing->source_quantity, 2) }} {{ $viewing->sourceItem->baseUnit->abbreviation ?? '' }}
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Estado</label>
                            @if($viewing->status === 'voided')
                                <span class="badge badge-secondary">Anulada</span>
                            @else
                                <span class="badge badge-success">Confirmada</span>
                            @endif
                        </div>
                    </div>

                    <div class="row mt-2">
                        <div class="col-md-6">
                            <label class="font-weight-bold d-block">Producto resultante (aprovechable)</label>
                            {{ $detail->outputItem->name ?? '-' }}
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Cantidad aprovechable</label>
                            {{ number_format($detail->quantity ?? 0, 2) }} {{ $detail->outputItem->baseUnit->abbreviation ?? '' }}
                            @if($viewing->source_quantity > 0)
                                <small class="text-muted d-block">({{ number_format((($detail->quantity ?? 0) / $viewing->source_quantity) * 100, 1) }}% aprovechable)</small>
                            @endif
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Fecha</label>
                            {{ $viewing->event_date->format('d/m/Y') }}
                        </div>
                    </div>

                    <div class="alert alert-info mt-3">
                        <strong>Merma:</strong> {{ number_format($viewing->source_quantity - ($detail->quantity ?? 0), 2) }} {{ $viewing->sourceItem->baseUnit->abbreviation ?? '' }}
                        &nbsp;|&nbsp;
                        <strong>Costo recuperado:</strong> ${{ number_format($detail->unit_cost ?? 0, 2) }} por unidad
                        <span class="text-muted">(costo de origen era ${{ number_format($viewing->source_unit_cost, 2) }})</span>
                    </div>

                    <div class="row mt-2">
                        <div class="col-md-6">
                            <label class="font-weight-bold d-block">Motivo</label>
                            {{ \App\Models\InventoryTransformation::$reasons[$viewing->reason] ?? $viewing->reason }}
                        </div>
                    </div>

                    @if($viewing->notes)
                        <div class="form-group mt-2">
                            <label class="font-weight-bold d-block">Notas</label>
                            {{ $viewing->notes }}
                        </div>
                    @endif

                    <small class="text-muted d-block mt-3">
                        Registrado por {{ $viewing->createdBy->name ?? '-' }} el {{ $viewing->created_at->format('d/m/Y H:i') }}.
                    </small>

                </div>
            @endif

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cerrar</button>
            </div>

        </div>
    </div>
</div>
