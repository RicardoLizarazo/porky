<div class="modal fade" id="modal-view" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-drumstick-bite mr-2"></i>
                    Desposte #{{ $viewing->id ?? '' }}
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            @if($viewing)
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
                        <div class="col-md-4">
                            <label class="font-weight-bold d-block">Producto que entró completo</label>
                            {{ $viewing->sourceItem->name ?? '-' }}
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Cantidad despostada</label>
                            {{ number_format($viewing->source_quantity, 2) }} {{ $viewing->sourceItem->baseUnit->abbreviation ?? '' }}
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Fecha</label>
                            {{ $viewing->event_date->format('d/m/Y') }}
                        </div>
                        <div class="col-md-2">
                            <label class="font-weight-bold d-block">Estado</label>
                            @if($viewing->status === 'voided')
                                <span class="badge badge-secondary">Anulada</span>
                            @else
                                <span class="badge badge-success">Confirmada</span>
                            @endif
                        </div>
                    </div>

                    @if($viewing->purchase)
                        <div class="form-group mt-2">
                            <label class="font-weight-bold d-block">Compra de origen</label>
                            {{ $viewing->purchase->supplier->name ?? '-' }} — Factura {{ $viewing->purchase->invoice_number }}
                            ({{ $viewing->purchase->purchase_date->format('d/m/Y') }})
                        </div>
                    @endif

                    @if($viewing->notes)
                        <div class="form-group mt-2">
                            <label class="font-weight-bold d-block">Notas</label>
                            {{ $viewing->notes }}
                        </div>
                    @endif

                    <hr>
                    <h5>Piezas resultantes</h5>

                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Pieza</th>
                                    <th>Cantidad</th>
                                    <th>Valor asignado</th>
                                    <th>Costo asignado</th>
                                    <th>Costo unitario</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($viewing->details as $detail)
                                    <tr>
                                        <td>{{ $detail->outputItem->name ?? '-' }}</td>
                                        <td>{{ number_format($detail->quantity, 2) }} {{ $detail->outputItem->baseUnit->abbreviation ?? '' }}</td>
                                        <td>{{ number_format($detail->assigned_value, 2) }}</td>
                                        <td>${{ number_format($detail->allocated_cost, 2) }}</td>
                                        <td>${{ number_format($detail->unit_cost, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="3" class="text-right">Costo total del origen:</th>
                                    <th colspan="2">${{ number_format($viewing->total_cost, 2) }}</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <small class="text-muted">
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
