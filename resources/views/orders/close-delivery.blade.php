{{-- Medios de pago de un domicilio: uno o varios, con su valor. Se abre al
     marcarlo Entregado o con el botón de medios de pago. --}}
<div class="modal fade" id="modal-close-delivery" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas {{ $closing_deliver ? 'fa-check-circle' : 'fa-credit-card' }} mr-2"></i>
                    {{ $closing_deliver ? 'Entregar domicilio' : 'Medios de pago' }} #{{ $closing_order_id }}
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="confirmCloseDelivery">
                <div class="modal-body">
                    @if($closing_order_id)
                        @php $remaining = $this->closingRemaining(); @endphp

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <small class="text-muted d-block">Cliente</small>
                                <strong>{{ $closing_summary['customer'] ?? '' }}</strong>
                                @unless($closing_deliver)
                                    <small class="d-block text-muted">Estado: {{ $closing_summary['status'] ?? '' }} (no cambia)</small>
                                @endunless
                            </div>
                            <div class="text-right">
                                <small class="text-muted d-block">Total a cobrar</small>
                                <strong class="h4 mb-0">${{ number_format($closing_summary['total'] ?? 0, 0, ',', '.') }}</strong>
                            </div>
                        </div>

                        <label class="font-weight-bold d-block">¿Con qué pagó?</label>

                        @foreach($closing_payments as $i => $line)
                            <div class="delivery-pay-line" wire:key="pay-line-{{ $i }}">
                                <select class="form-control" wire:model.live="closing_payments.{{ $i }}.method_id" aria-label="Medio de pago">
                                    <option value="">Medio...</option>
                                    @foreach($closingMethods as $method)
                                        <option value="{{ $method->id }}">
                                            {{ $method->name }}{{ $method->is_active ? '' : ' (inactivo)' }}
                                        </option>
                                    @endforeach
                                </select>

                                <div class="input-group">
                                    <div class="input-group-prepend"><span class="input-group-text">$</span></div>
                                    <input type="text" inputmode="numeric" autocomplete="off" class="form-control text-right"
                                           aria-label="Valor" onfocus="this.select()"
                                           wire:model.live.debounce.400ms="closing_payments.{{ $i }}.amount">
                                </div>

                                @if(count($closing_payments) > 1)
                                    @if($remaining > 0)
                                        <button type="button" class="btn btn-outline-secondary" wire:click="fillRemaining({{ $i }})"
                                                title="Poner aquí lo que falta">
                                            <i class="fas fa-fill-drip"></i>
                                        </button>
                                    @endif
                                    <button type="button" class="btn btn-outline-danger" wire:click="removePaymentLine({{ $i }})" title="Quitar">
                                        <i class="fas fa-times"></i>
                                    </button>
                                @endif
                            </div>
                        @endforeach

                        @if(count($closing_payments) < $closingMethods->count())
                            <button type="button" class="btn btn-link px-0" wire:click="addPaymentLine">
                                <i class="fas fa-plus mr-1"></i> Agregar otro medio de pago
                            </button>
                        @endif

                        <div class="delivery-pay-status {{ abs($remaining) < 0.01 ? 'is-ok' : 'is-off' }}">
                            @if(abs($remaining) < 0.01)
                                <i class="fas fa-check-circle mr-1"></i> Pago completo
                            @elseif($remaining > 0)
                                Falta ${{ number_format($remaining, 0, ',', '.') }}
                            @else
                                Sobra ${{ number_format(abs($remaining), 0, ',', '.') }}
                            @endif
                        </div>

                        @error('closing_payments')
                            <div class="text-danger small mt-2">{{ $message }}</div>
                        @enderror
                    @endif
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-cef btn-cef-cancel" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i> Cancelar
                    </button>

                    <button type="submit" class="btn btn-cef btn-cef-create"
                            @disabled(!$closing_order_id || abs($this->closingRemaining()) >= 0.01)>
                        <span wire:loading.remove wire:target="confirmCloseDelivery">
                            <i class="fas fa-check mr-1"></i> {{ $closing_deliver ? 'Marcar entregado' : 'Guardar' }}
                        </span>
                        <span wire:loading wire:target="confirmCloseDelivery">
                            <span class="spinner-border spinner-border-sm"></span> Guardando...
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('css')
<style>
    .delivery-pay-line {
        display: flex;
        gap: 6px;
        margin-bottom: 8px;
    }

    .delivery-pay-line select { flex: 1 1 45%; }
    .delivery-pay-line .input-group { flex: 1 1 45%; }
    .delivery-pay-line .btn { flex: 0 0 auto; }

    .delivery-pay-status {
        margin-top: 6px;
        padding: 8px 12px;
        border-radius: 8px;
        font-weight: 700;
        text-align: center;
    }

    .delivery-pay-status.is-ok { background: #e8f5e9; color: #2e7d32; }
    .delivery-pay-status.is-off { background: #fff3e0; color: #e65100; }
</style>
@endpush
