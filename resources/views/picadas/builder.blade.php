@php use App\Services\Picadas\PicadaComposer; @endphp
<div>
    @if($product)
        <div class="picada-overlay">
            <div class="picada-sheet" role="dialog" aria-modal="true" aria-label="Armar picada">

                <div class="picada-head">
                    <div>
                        <div class="picada-title">{{ $product->name }}</div>
                        <small>Arma el contenido a gusto del cliente</small>
                    </div>
                    <button type="button" class="picada-close" wire:click="close" aria-label="Cerrar">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <div class="picada-body">

                    @if($notice)
                        <div class="picada-notice"><i class="fas fa-info-circle mr-1"></i>{{ $notice }}</div>
                    @endif

                    @foreach($result['lines'] as $itemId => $line)
                        @php
                            $isRemoved = $line['removed'];
                            $byValue = !$line['locked'] && PicadaComposer::byValue($line['unit']);
                            $extra = $byValue ? PicadaComposer::extraValue($line) : 0;
                            $fromSwaps = $line['locked'] || $line['base'] <= 0 ? 0 : ($line['quantity'] - $line['own']) * $line['unit_value'];
                            $isChanged = abs($line['quantity'] - $line['base']) > PicadaComposer::TOLERANCE;
                        @endphp

                        <div class="picada-row {{ $isRemoved ? 'is-removed' : ($isChanged ? 'is-changed' : '') }}"
                             wire:key="picada-{{ $product->id }}-{{ $itemId }}">

                            <div class="picada-row-top">
                                <div class="picada-name">
                                    {{ $line['name'] }}
                                    <small>
                                        @if($line['base'] <= 0)
                                            Agregado como reemplazo
                                        @elseif($byValue)
                                            Normal: {{ PicadaComposer::formatMoney($line['base'] * $line['unit_value']) }}
                                        @else
                                            Normal: {{ PicadaComposer::formatQuantity($line['base'], $line['unit']) }}
                                            @if(!$line['locked'])
                                                · {{ PicadaComposer::formatMoney($line['unit_value']) }} c/u
                                            @endif
                                        @endif
                                        @if($fromSwaps > 0)
                                            · +{{ PicadaComposer::formatMoney($fromSwaps) }} por cambio
                                        @endif
                                    </small>
                                </div>

                                @if($line['locked'])
                                    <span class="picada-locked">
                                        <i class="fas fa-lock mr-1"></i>{{ $line['fixed'] ? 'No se cambia' : 'Sin valor configurado' }}
                                    </span>
                                @elseif($line['portions'])
                                    {{-- Cada porción tiene su propio botón, abajo --}}
                                @elseif($isRemoved)
                                    <button type="button" class="picada-btn-restore" wire:click="restoreComponent({{ $itemId }})">
                                        <i class="fas fa-undo mr-1"></i>Devolver
                                    </button>
                                @elseif($line['base'] > 0)
                                    <button type="button" class="picada-btn-remove" wire:click="removeComponent({{ $itemId }})">
                                        <i class="fas fa-trash-alt mr-1"></i>Quitar
                                    </button>
                                @endif
                            </div>

                            {{-- Trae varias (2 longanizas): cada una se quita o se cambia aparte --}}
                            @for($part = 0; $part < $line['portions']; $part++)
                                @php $partRemoved = isset($line['parts'][$part]); @endphp

                                <div class="picada-part {{ $partRemoved ? 'is-removed' : '' }}" wire:key="part-{{ $itemId }}-{{ $part }}">
                                    <div class="picada-row-top">
                                        <div class="picada-part-name">
                                            {{ $byValue ? 'Porción' : $line['name'] }} {{ $part + 1 }} de {{ $line['portions'] }}
                                            <small>{{ PicadaComposer::formatMoney($line['portion'] * $line['unit_value']) }}</small>
                                        </div>

                                        @if($partRemoved)
                                            <button type="button" class="picada-btn-restore" wire:click="restorePart({{ $itemId }}, {{ $part }})">
                                                <i class="fas fa-undo mr-1"></i>Devolver
                                            </button>
                                        @else
                                            <button type="button" class="picada-btn-remove" wire:click="removePart({{ $itemId }}, {{ $part }})">
                                                <i class="fas fa-trash-alt mr-1"></i>Quitar
                                            </button>
                                        @endif
                                    </div>

                                    @if($partRemoved && !empty($options[$itemId]))
                                        <div class="picada-swap">
                                            <small>Cambiar por… Si no eliges, se descuenta del valor.</small>
                                            <div class="picada-chips">
                                                @foreach($options[$itemId] as $targetId => $option)
                                                    <button type="button"
                                                            class="picada-chip {{ $line['parts'][$part] === $targetId ? 'active' : '' }}"
                                                            wire:click="swapPart({{ $itemId }}, {{ $part }}, {{ $targetId }})">
                                                        {{ $option['name'] }}
                                                        <strong>{{ $option['detail'] }}</strong>
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endfor

                            @if(!$line['locked'] && !$isRemoved)
                                <div class="picada-qty">
                                    <button type="button" wire:click="step({{ $itemId }}, -1)"
                                            @disabled($line['own'] <= $line['min_own'] + PicadaComposer::TOLERANCE) aria-label="Menos">−{{ $byValue ? PicadaComposer::formatMoney(PicadaComposer::VALUE_STEP) : '' }}</button>

                                    @if($byValue)
                                    <div class="picada-qty-value is-money">
                                        <small>{{ $extra < 0 ? 'De menos' : 'Adicional' }}</small>
                                        <input type="text" inputmode="numeric" autocomplete="off"
                                               aria-label="Valor adicional en pesos"
                                               value="{{ number_format($extra, 0, ',', '.') }}"
                                               wire:key="val-{{ $itemId }}-{{ $extra }}"
                                               onfocus="this.select()"
                                               wire:change="setValue({{ $itemId }}, $event.target.value)">
                                        <span>$</span>
                                    </div>
                                    @else
                                    <div class="picada-qty-value">
                                        <input type="number" inputmode="decimal" min="0" step="any"
                                               value="{{ $line['quantity'] + 0 }}"
                                               wire:key="qty-{{ $itemId }}-{{ $line['quantity'] }}"
                                               wire:change="setQuantity({{ $itemId }}, $event.target.value)">
                                        <span>{{ $line['unit'] }}</span>
                                    </div>
                                    @endif

                                    <button type="button" wire:click="step({{ $itemId }}, 1)" aria-label="Más">+{{ $byValue ? PicadaComposer::formatMoney(PicadaComposer::VALUE_STEP) : '' }}</button>
                                </div>
                            @endif

                            @if($isRemoved && !$line['portions'] && !empty($options[$itemId]))
                                <div class="picada-swap">
                                    <small>
                                        Cambiar por
                                        <strong>(equivale a ${{ number_format($line['base'] * $line['unit_value'], 0, ',', '.') }})</strong>.
                                        Si no eliges, se descuenta del valor.
                                    </small>

                                    <div class="picada-chips">
                                        @foreach($options[$itemId] as $targetId => $option)
                                            <button type="button"
                                                    class="picada-chip {{ ($line['swaps'][0]['to'] ?? null) === $targetId ? 'active' : '' }}"
                                                    wire:click="swap({{ $itemId }}, {{ $targetId }})">
                                                {{ $option['name'] }}
                                                <strong>{{ $option['detail'] }}</strong>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach

                    @if($result['changed'])
                        <div class="picada-summary">
                            <strong>Cambios</strong>
                            @foreach($result['modifications'] as $text)
                                <div>• {{ $text }}</div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="picada-foot">
                    <div class="picada-price">
                        <div>
                            <small>Valor de la picada</small>
                            @if($result['price'] != $result['base_price'])
                                <small class="picada-price-old">
                                    ${{ number_format($result['base_price'], 0, ',', '.') }}
                                    ({{ $result['price'] > $result['base_price'] ? '+' : '−' }}${{ number_format(abs($result['price'] - $result['base_price']), 0, ',', '.') }})
                                </small>
                            @endif
                        </div>
                        <div class="picada-price-now">${{ number_format($result['price'], 0, ',', '.') }}</div>
                    </div>

                    <div class="picada-actions">
                        @if($result['changed'])
                            <button type="button" class="picada-btn picada-btn-light" wire:click="resetContent">Dejar normal</button>
                        @else
                            <button type="button" class="picada-btn picada-btn-light" wire:click="close">Cancelar</button>
                        @endif

                        <button type="button" class="picada-btn picada-btn-main"
                                wire:click="confirm" wire:loading.attr="disabled"
                                @disabled($result['empty'])>
                            {{ $result['empty'] ? 'Picada vacía' : 'Confirmar' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

@push('css')
<style>
.picada-overlay {
    position: fixed;
    inset: 0;
    background: rgba(20,10,10,.55);
    z-index: 1200;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
}

.picada-sheet {
    background: #fff;
    border-radius: 16px;
    width: 100%;
    max-width: 560px;
    max-height: 92vh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    color: var(--brand-dark, #140a0a);
}

.picada-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 14px 16px;
    background: var(--brand-primary, #c62828);
    color: #fff;
}

.picada-title { font-size: 1.15rem; font-weight: 800; line-height: 1.2; }

.picada-close {
    width: 44px;
    height: 44px;
    border: none;
    border-radius: 50%;
    background: rgba(255,255,255,.18);
    color: #fff;
    flex-shrink: 0;
}

.picada-body {
    padding: 12px;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    flex: 1 1 auto;
}

.picada-notice {
    background: #fff8e1;
    border: 1px solid #ffe082;
    border-radius: 10px;
    padding: 8px 12px;
    margin-bottom: 10px;
    font-size: .85rem;
}

.picada-row {
    border: 1.5px solid var(--brand-border, #f1d2bd);
    border-radius: 12px;
    padding: 10px 12px;
    margin-bottom: 8px;
}

.picada-row.is-changed { border-color: #f9a825; background: #fffdf3; }
.picada-row.is-removed { border-color: #e57373; background: #fff5f5; }
.picada-row.is-removed .picada-name { text-decoration: line-through; color: #a33; }

.picada-part { margin-top: 8px; padding: 8px 10px; border: 1px dashed var(--brand-border, #f1d2bd); border-radius: 10px; background: #fff; }
.picada-part.is-removed { border-color: #e57373; background: #fff5f5; }
.picada-part-name { font-weight: 700; font-size: .92rem; }
.picada-part-name small { display: block; font-weight: 400; color: #777; }
.picada-part.is-removed .picada-part-name { text-decoration: line-through; color: #a33; }

.picada-row-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.picada-name { font-weight: 800; line-height: 1.2; }
.picada-name small { display: block; font-weight: 400; color: #777; text-decoration: none; }
.picada-locked { font-size: .75rem; color: #8e6a00; text-align: right; }

.picada-btn-remove,
.picada-btn-restore {
    min-height: 44px;
    padding: 0 12px;
    border-radius: 10px;
    border: 1.5px solid #e57373;
    background: #fff;
    color: #b71c1c;
    font-weight: 700;
    flex-shrink: 0;
}

.picada-btn-restore { border-color: #66bb6a; color: #2e7d32; }

.picada-qty {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 8px;
}

.picada-qty > button {
    min-width: 48px;
    padding: 0 10px;
    height: 48px;
    border-radius: 12px;
    border: none;
    background: var(--brand-light-alt, #fbe9e7);
    color: var(--brand-primary, #c62828);
    font-size: 1.1rem;
    font-weight: 800;
    flex-shrink: 0;
}

.picada-qty > button[disabled] { opacity: .35; }

.picada-qty-value { position: relative; flex: 1 1 auto; }

.picada-qty-value input {
    width: 100%;
    height: 48px;
    border: 1.5px solid var(--brand-border, #f1d2bd);
    border-radius: 12px;
    text-align: center;
    font-size: 1.1rem; /* >= 16px: evita el zoom automático en iPhone */
    font-weight: 800;
    padding: 0 44px 0 12px;
    background: #fff;
    -moz-appearance: textfield;
}

.picada-qty-value input::-webkit-inner-spin-button,
.picada-qty-value input::-webkit-outer-spin-button { -webkit-appearance: none; margin: 0; }

.picada-qty-value span {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #777;
    font-size: .85rem;
}

.picada-qty-value.is-money input { padding: 16px 24px 0; }
.picada-qty-value.is-money span { right: auto; left: 12px; top: 64%; }
.picada-qty-value small { position: absolute; left: 0; right: 0; top: 3px; z-index: 1; text-align: center; color: #777; font-size: .7rem; pointer-events: none; }

.picada-swap { margin-top: 8px; }
.picada-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 6px; }

.picada-chip {
    min-height: 48px;
    padding: 6px 12px;
    border: 2px solid var(--brand-border, #f1d2bd);
    border-radius: 12px;
    background: #fff;
    text-align: left;
    line-height: 1.15;
    color: inherit;
}

.picada-chip strong { display: block; color: var(--brand-primary, #c62828); }

.picada-chip.active {
    background: var(--brand-primary, #c62828);
    border-color: var(--brand-primary, #c62828);
    color: #fff;
}

.picada-chip.active strong { color: #fff; }

.picada-summary {
    background: #fff8e1;
    border-radius: 12px;
    padding: 10px 12px;
    font-size: .9rem;
}

.picada-foot {
    border-top: 1px solid #eee;
    padding: 12px;
    padding-bottom: calc(12px + env(safe-area-inset-bottom, 0px));
    background: #fff;
}

.picada-price { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.picada-price small { display: block; color: #777; }
.picada-price-now { font-size: 1.7rem; font-weight: 800; color: var(--brand-primary-dark, #8e0000); }

.picada-actions { display: flex; gap: 10px; }

.picada-btn {
    flex: 1 1 0;
    min-height: 52px;
    border: none;
    border-radius: 12px;
    font-weight: 800;
}

.picada-btn-light { background: #eee; color: #444; }
.picada-btn-main { background: var(--brand-primary, #c62828); color: #fff; }
.picada-btn[disabled] { opacity: .5; }

/* Botón que abre el armador y resumen de cambios en los carritos */
.btn-armar-picada {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 40px;
    margin-top: 6px;
    padding: 4px 12px;
    border: 1.5px solid var(--brand-primary, #c62828);
    border-radius: 10px;
    background: #fff;
    color: var(--brand-primary, #c62828);
    font-size: .82rem;
    font-weight: 800;
}

.picada-changes { margin-top: 4px; font-size: .8rem; font-weight: 700; color: #8e6a00; }

/* Celular: hoja inferior, al alcance del pulgar */
@media (max-width: 767.98px) {
    .picada-overlay { align-items: flex-end; padding: 0; }
    .picada-sheet { max-width: 100%; max-height: 94vh; max-height: 94dvh; border-radius: 20px 20px 0 0; }
}
</style>
@endpush

@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('picada-error', (event) => {
            Swal.fire({ icon: 'warning', title: 'No se pudo armar la picada', text: event.message });
        });
    });
</script>
@endpush
