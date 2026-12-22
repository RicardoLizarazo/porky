<div class="modal fade" id="modal-view" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-industry mr-2"></i>
                    Tanda de Producción #{{ $viewing->id ?? '' }}
                </h4>
                <button type="button" class="close" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            @if($viewing)
                <div class="modal-body">

                    @if($viewing->status === 'voided')
                        <div class="alert alert-secondary">
                            <strong>Esta tanda fue anulada</strong>
                            el {{ optional($viewing->voided_at)->format('d/m/Y H:i') }}
                            por {{ $viewing->voidedBy->name ?? '-' }}.
                            @if($viewing->void_reason)
                                <br>Motivo: {{ $viewing->void_reason }}
                            @endif
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-md-5">
                            <label class="font-weight-bold d-block">Producto producido</label>
                            {{ $viewing->outputItem->name ?? '-' }}
                        </div>
                        <div class="col-md-3">
                            <label class="font-weight-bold d-block">Cantidad producida</label>
                            {{ number_format($viewing->quantity_produced, 2) }} {{ $viewing->outputItem->baseUnit->abbreviation ?? '' }}
                        </div>
                        <div class="col-md-2">
                            <label class="font-weight-bold d-block">Fecha</label>
                            {{ $viewing->batch_date->format('d/m/Y') }}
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

                    @if($viewing->notes)
                        <div class="form-group mt-2">
                            <label class="font-weight-bold d-block">Notas</label>
                            {{ $viewing->notes }}
                        </div>
                    @endif

                    <hr>
                    <h5>Consumo de insumos</h5>

                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Insumo</th>
                                    <th>Se consumió</th>
                                    <th>Costo unitario</th>
                                    <th>Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($viewing->ingredients as $line)
                                    <tr>
                                        <td>{{ $line->ingredientItem->name ?? '-' }}</td>
                                        <td>{{ number_format($line->quantity_consumed, 2) }} {{ $line->ingredientItem->baseUnit->abbreviation ?? '' }}</td>
                                        <td>${{ number_format($line->unit_cost, 2) }}</td>
                                        <td>${{ number_format($line->subtotal, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="3" class="text-right">Costo total:</th>
                                    <th>${{ number_format($viewing->total_cost, 2) }}</th>
                                </tr>
                                <tr>
                                    <th colspan="3" class="text-right">Costo por unidad producida:</th>
                                    <th>${{ number_format($viewing->unit_cost, 2) }}</th>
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
