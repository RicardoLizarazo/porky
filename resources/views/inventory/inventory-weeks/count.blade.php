<div class="container-fluid">

    <div class="row mb-3">
        <div class="col-12">
            <a href="{{ route('inventory-weeks') }}" class="btn btn-secondary btn-sm mb-2">
                <i class="fas fa-arrow-left mr-1"></i> Volver a Cierre Semanal
            </a>
            <h4>
                Semana {{ $week->start_date->format('d/m/Y') }} — {{ $week->end_date->format('d/m/Y') }}
                @if($isClosed)
                    <span class="badge badge-success">Cerrada</span>
                @else
                    <span class="badge badge-warning">Abierta</span>
                @endif
            </h4>
        </div>
    </div>

    @if($isClosed)
        <div class="alert alert-success">
            Esta semana ya fue cerrada el {{ $week->closed_at?->format('d/m/Y H:i') }} por {{ $week->closedBy->name ?? '-' }}.
            El conteo capturado queda como referencia y no se puede modificar.
            El stock y la diferencia que se muestran son los del momento del conteo, no el stock actual.
            @if($week->notes)
                <div class="mt-2"><strong>Nota:</strong> {!! nl2br(e($week->notes)) !!}</div>
            @endif
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            <div class="row mb-3">
                <div class="col-md-6">
                    <div class="input-group input-group-sm">
                        <div class="input-group-prepend">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                        </div>
                        <input type="text" class="form-control"
                               placeholder="Buscar producto por nombre o código..."
                               wire:model.live.debounce.300ms="search">
                        @if($search !== '')
                            <div class="input-group-append">
                                <button type="button" class="btn btn-outline-secondary" wire:click="$set('search', '')" title="Limpiar búsqueda">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
                <div class="col-md-6 text-md-right text-muted small pt-2">
                    Mostrando {{ count($visibleItems) }} de {{ count($items) }} productos
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Tipo</th>
                            <th>Stock del sistema</th>
                            <th style="width:150px;">Unidad de conteo</th>
                            <th style="width:160px;">Cantidad contada</th>
                            <th>Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($visibleItems as $item)
                            @php
                                $diff = $this->differenceFor($item->id);
                                $systemQty = $this->systemQuantityFor($item->id);
                                $snapshot = $snapshots[$item->id] ?? null;
                                $unitOptions = $this->unitOptionsFor($item->id, $items);
                                $selectedUnitId = (int) ($countUnit[$item->id] ?? $item->base_unit_id);
                                $countedBase = $this->countedBaseFor($item->id);
                                $suspicious = $isClosed ? null : $this->suspiciousCountFor($item->id);
                            @endphp
                            <tr wire:key="count-row-{{ $item->id }}" class="{{ $suspicious ? 'table-warning' : '' }}">
                                <td>{{ $item->name }}</td>
                                <td>{{ $item->type_label }}</td>
                                <td>
                                    @if($systemQty === null)
                                        <span class="text-muted">-</span>
                                    @else
                                        {{ number_format($systemQty, 2) }} {{ $item->baseUnit->abbreviation ?? '' }}
                                        @if($snapshot)
                                            <br><small class="text-muted">al contar</small>
                                        @endif
                                    @endif
                                </td>
                                <td>
                                    @if(count($unitOptions) > 1)
                                        <select class="form-control form-control-sm"
                                                wire:model.live="countUnit.{{ $item->id }}"
                                                {{ $isClosed ? 'disabled' : '' }}>
                                            @foreach($unitOptions as $option)
                                                <option value="{{ $option['id'] }}">{{ $option['label'] }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <span class="text-muted">{{ $unitOptions[0]['label'] ?? '' }}</span>
                                    @endif
                                </td>
                                <td>
                                    {{-- Separador de miles "." y decimales "," para evitar
                                         confusiones al digitar (2.000 = dos mil). --}}
                                    <div x-data="countedInput({{ $item->id }})">
                                        <input type="text" inputmode="decimal" autocomplete="off"
                                               class="form-control form-control-sm text-right"
                                               placeholder="0"
                                               x-ref="input"
                                               x-on:input="onInput($event)"
                                               x-on:blur="onBlur()"
                                               {{ $isClosed ? 'disabled' : '' }}>
                                    </div>
                                    @if($countedBase !== null && $selectedUnitId !== (int) $item->base_unit_id)
                                        <small class="text-muted d-block">= {{ number_format($countedBase, 2) }} {{ $item->baseUnit->abbreviation ?? '' }}</small>
                                    @endif
                                    @if($suspicious)
                                        <small class="text-danger d-block">
                                            <i class="fas fa-exclamation-triangle mr-1"></i>{{ $suspicious }}
                                        </small>
                                    @endif
                                    @if($snapshot && $snapshot['counted_at'])
                                        <small class="text-muted">Contado {{ $snapshot['counted_at'] }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if($diff)
                                        <span class="{{ $diff['value'] < 0 ? 'text-danger' : ($diff['value'] > 0 ? 'text-success' : '') }}">
                                            {{ $diff['quantity'] > 0 ? '+' : '' }}{{ number_format($diff['quantity'], 2) }} {{ $item->baseUnit->abbreviation ?? '' }}
                                            (${{ number_format($diff['value'], 2) }})
                                        </span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted">
                                    Ningún producto coincide con "{{ $search }}".
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if(!$isClosed)
            <div class="card-footer d-flex justify-content-between">
                <button type="button" class="btn btn-outline-primary" wire:click="saveCounts">
                    <i class="fas fa-save mr-1"></i> Guardar conteo
                </button>

                <button type="button" class="btn btn-success" wire:click="$dispatch('confirmCloseWeek')">
                    <i class="fas fa-lock mr-1"></i> Cerrar semana
                </button>
            </div>
        @endif
    </div>

</div>
@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        /**
         * Campo "Cantidad contada" con formato colombiano: "." para miles y
         * "," para decimales (máx. 4). Se formatea mientras se digita y al
         * servidor se envía el número limpio (2.000 → 2000; 2,5 → 2.5).
         */
        Alpine.data('countedInput', (itemId) => ({
            timer: null,

            init() {
                this.render(this.$wire.counted[itemId]);

                // Si el servidor cambia la cantidad (p. ej. al cambiar la unidad
                // de conteo) se refleja en el campo sin pisar lo que se digita.
                this.$watch(() => this.$wire.counted[itemId], (value) => {
                    if (this.parse(this.$refs.input.value) !== this.toNumber(value)) {
                        this.render(value);
                    }
                });
            },

            toNumber(value) {
                if (value === null || value === undefined || value === '') return null;
                const n = Number(value);
                return isNaN(n) ? null : n;
            },

            groupThousands(digits) {
                return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            },

            format(value) {
                const n = this.toNumber(value);
                if (n === null) return '';
                const [intPart, decPart] = n.toFixed(4).replace(/\.?0+$/, '').split('.');
                return this.groupThousands(intPart) + (decPart ? ',' + decPart : '');
            },

            parse(text) {
                const clean = String(text ?? '').replace(/\./g, '').replace(',', '.').trim();
                if (clean === '' || clean === '.') return null;
                const n = Number(clean);
                return isNaN(n) ? null : n;
            },

            render(value) {
                this.$refs.input.value = this.format(value);
            },

            onInput(event) {
                const el = event.target;
                const raw = el.value;

                // Cuántos dígitos/comas hay antes del cursor, para devolverlo
                // al mismo sitio después de reformatear.
                const before = raw.slice(0, el.selectionStart).replace(/[^\d,]/g, '').length;

                const clean = raw.replace(/[^\d,]/g, '');
                const comma = clean.indexOf(',');
                const intPart = comma === -1 ? clean : clean.slice(0, comma);
                const decPart = comma === -1 ? null : clean.slice(comma + 1).replace(/,/g, '').slice(0, 4);

                const formatted = this.groupThousands(intPart) + (decPart !== null ? ',' + decPart : '');
                el.value = formatted;

                let pos = 0, seen = 0;
                while (pos < formatted.length && seen < before) {
                    if (/[\d,]/.test(formatted[pos])) seen++;
                    pos++;
                }
                el.setSelectionRange(pos, pos);

                clearTimeout(this.timer);
                this.timer = setTimeout(() => this.push(), 400);
            },

            onBlur() {
                clearTimeout(this.timer);
                this.push();
                this.render(this.parse(this.$refs.input.value));
            },

            push() {
                const value = this.parse(this.$refs.input.value);
                if (value !== this.toNumber(this.$wire.counted[itemId])) {
                    this.$wire.set('counted.' + itemId, value);
                }
            },
        }));

        // Conteos 10 veces mayores o menores que el sistema (casi siempre un
        // error de unidad): se listan y se pide confirmar antes de guardar/cerrar.
        Livewire.on('confirm-suspicious-counts', ({ items, action }) => {
            const list = document.createElement('ul');
            list.className = 'text-left small mb-0';
            items.forEach((item) => {
                const li = document.createElement('li');
                const name = document.createElement('strong');
                name.textContent = item.name + ': ';
                li.append(name, item.message);
                list.append(li);
            });

            Swal.fire({
                title: 'Revise estos conteos',
                html: list,
                icon: 'warning',
                width: 700,
                showCancelButton: true,
                confirmButtonColor: '#ffc107',
                cancelButtonColor: '#6c757d',
                confirmButtonText: action === 'closeWeek' ? 'Están bien, cerrar semana' : 'Están bien, guardar',
                cancelButtonText: 'Corregir'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call(action, true);
                }
            });
        });

        Livewire.on('counts-saved', () => {
            Swal.fire({ icon: 'success', title: 'Conteo guardado', showConfirmButton: false, timer: 1500 });
        });

        Livewire.on('confirmCloseWeek', () => {
            Swal.fire({
                title: '¿Cerrar esta semana?',
                text: 'El inventario del sistema se ajustará para que quede igual al conteo físico. No podrás volver a capturar el conteo de esta semana.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, cerrar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('closeWeek');
                }
            });
        });

        Livewire.on('week-closed', () => {
            Swal.fire({ icon: 'success', title: 'Semana cerrada', text: 'El inventario quedó ajustado al conteo físico.', showConfirmButton: false, timer: 2000 });
        });

        Livewire.on('error', (message) => {
            Swal.fire({ icon: 'error', title: 'No se pudo completar la acción', text: Array.isArray(message) ? message[0] : message });
        });
    });
</script>
@endpush
