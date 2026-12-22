@php
    $qty = fn($value) => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    $signed = fn($value) => ((float) $value > 0 ? '+' : '') . $qty($value);
@endphp

<div class="container-fluid">

    <div class="card mb-3">
        <div class="card-body">
            <div class="row align-items-end">
                <div class="col-md-3">
                    <label class="font-weight-bold">Buscar producto</label>
                    <input type="text" class="form-control" placeholder="Nombre..." wire:model.live.debounce.300ms="search">
                </div>
                <div class="col-md-3">
                    <label class="font-weight-bold">Mostrar</label>
                    <select class="form-control" wire:model.live="status">
                        <option value="all">Todos</option>
                        <option value="negative">Sólo en negativo</option>
                        <option value="moved">Con movimientos en el rango</option>
                        <option value="mismatch">Con descuadre</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="font-weight-bold">Desde</label>
                    <input type="date" class="form-control" wire:model.live="date_from">
                </div>
                <div class="col-md-2">
                    <label class="font-weight-bold">Hasta</label>
                    <input type="date" class="form-control" wire:model.live="date_to">
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-outline-success btn-block" wire:click="exportSummary">
                        <i class="fas fa-file-excel mr-1"></i> Excel
                    </button>
                </div>
            </div>
            <small class="text-muted d-block mt-2">Sin fechas se muestra todo el historial del kardex.</small>
        </div>
    </div>

    <div class="alert {{ $negativeCount > 0 ? 'alert-danger' : 'alert-success' }}">
        <strong>{{ $negativeCount }}</strong> producto(s) de inventario en negativo.
        @if($pendingIssues > 0)
            <a href="{{ route('inventory-sync-issues') }}" class="ml-2 alert-link">
                {{ $pendingIssues }} pendiente(s): productos vendidos sin descontar completo por falta de vínculo, ficha técnica o unidad configurada.
            </a>
        @endif
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="mb-1">Resumen por producto</h3>
            <small class="text-muted">
                Saldo final = saldo inicial + compras + ventas + desposte/merma/tandas + salidas manuales + ajustes.
                Todo está en la unidad base; las salidas van en negativo.
            </small>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm table-striped table-hover">
                    <thead>
                        <tr>
                            <th>Producto</th>
                            <th>Tipo</th>
                            <th class="text-right">Saldo inicial</th>
                            <th class="text-right">Compras</th>
                            <th class="text-right">Ventas</th>
                            <th class="text-right">Desposte / Merma / Tandas</th>
                            <th class="text-right">Salidas manuales</th>
                            <th class="text-right">Ajustes</th>
                            <th class="text-right">Saldo final</th>
                            <th class="text-right">Stock actual</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr wire:key="trace-{{ $row->id }}" class="{{ (int) $selectedItemId === $row->id ? 'table-active' : '' }}">
                                <td>
                                    {{ $row->name }}
                                    @if($row->difference != 0)
                                        <span class="badge badge-warning" title="El stock no coincide con la suma de sus movimientos">
                                            Descuadre {{ $signed($row->difference) }}
                                        </span>
                                    @endif
                                </td>
                                <td>{{ $row->type_label }}</td>
                                <td class="text-right">{{ $qty($row->opening) }}</td>
                                <td class="text-right">{{ $signed($row->purchases) }}</td>
                                <td class="text-right">{{ $signed($row->sales) }}</td>
                                <td class="text-right">{{ $signed($row->processes) }}</td>
                                <td class="text-right">{{ $signed($row->outputs) }}</td>
                                <td class="text-right">{{ $signed($row->adjustments) }}</td>
                                <td class="text-right font-weight-bold {{ $row->closing < 0 ? 'text-danger' : '' }}">{{ $qty($row->closing) }}</td>
                                <td class="text-right font-weight-bold {{ $row->stock < 0 ? 'text-danger' : '' }}">{{ $qty($row->stock) }} {{ $row->unit }}</td>
                                <td class="text-right">
                                    <button type="button" class="btn btn-xs btn-outline-primary"
                                            wire:click="selectItem({{ $row->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="selectItem({{ $row->id }})">
                                        Ver detalle
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted">Sin productos para este filtro.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modal-trace" tabindex="-1" wire:ignore.self>
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
    @if($selectedItem)
        @php
            $unit = $selectedItem->baseUnit->abbreviation ?? '';
            $unitName = $selectedItem->baseUnit->name ?? '';
            // Equivalente en la unidad mayor (ej. 108.870 Gr ≈ 108,87 Kl).
            $inBig = fn($value, $sign = false) => $bigUnit
                ? ($sign ? $signed(round($value / $bigUnit->factor, 3)) : $qty(round($value / $bigUnit->factor, 3))) . ' ' . $bigUnit->abbreviation
                : null;
        @endphp

            <div class="modal-header align-items-center">
                <h4 class="modal-title">
                    {{ $selectedItem->name }}:
                    <span class="{{ $selectedItem->stock < 0 ? 'text-danger' : '' }}">{{ $qty($selectedItem->stock) }} {{ $unit }}</span>
                    @if($bigUnit)
                        <small class="text-muted">({{ $inBig($selectedItem->stock) }})</small>
                    @endif
                </h4>
                <div class="ml-auto">
                    <button type="button" class="btn btn-sm btn-outline-success" wire:click="exportKardex">
                        <i class="fas fa-file-excel mr-1"></i> Kardex
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-dismiss="modal">Cerrar</button>
                </div>
            </div>
            <div class="modal-body">

                <h5>¿Por qué tiene este saldo?</h5>
                <ul>
                    <li>
                        En todo el historial entraron <strong>{{ $qty($diagnosis->entries) }} {{ $unit }}</strong>
                        y salieron <strong>{{ $qty(abs($diagnosis->exits)) }} {{ $unit }}</strong>.
                        @if($selectedItem->stock < 0)
                            Se ha descontado más de lo registrado como entrada: el sistema no frena una venta por falta de stock.
                        @endif
                    </li>

                    @if($diagnosis->negative_since)
                        <li class="text-danger">
                            Está en negativo desde el {{ $diagnosis->negative_since->created_at->format('d/m/Y H:i') }},
                            con {{ mb_strtolower($diagnosis->negative_since->type_label) }}
                            ({{ $diagnosis->negative_since->document }}).
                        </li>
                    @endif

                    @if($diagnosis->first_entry)
                        <li>
                            Primera entrada: {{ $diagnosis->first_entry->created_at->format('d/m/Y H:i') }}
                            ({{ mb_strtolower($diagnosis->first_entry->type_label) }}).
                            @if($diagnosis->sales_before_first_entry < 0)
                                Antes de esa fecha ya se habían vendido {{ $qty(abs($diagnosis->sales_before_first_entry)) }} {{ $unit }}.
                            @endif
                        </li>
                    @else
                        <li class="text-danger">
                            No tiene ninguna entrada registrada (compra, desposte, tanda o ajuste).
                        </li>
                    @endif

                    @if($diagnosis->zero_cost_sales > 0)
                        <li class="text-warning">
                            {{ $diagnosis->zero_cost_sales }} salida(s) por venta quedaron con costo $0 porque el ítem aún no tenía costo.
                        </li>
                    @endif

                    @if($diagnosis->orphan_lines > 0)
                        <li class="text-danger">
                            {{ $diagnosis->orphan_lines }} línea(s) de pedido eliminadas conservan su descuento
                            ({{ $qty($diagnosis->orphan_quantity) }} {{ $unit }}).
                        </li>
                    @endif

                    @if($diagnosis->cancelled_lines > 0)
                        <li class="text-danger">
                            {{ $diagnosis->cancelled_lines }} línea(s) de pedidos cancelados conservan su descuento
                            ({{ $qty($diagnosis->cancelled_quantity) }} {{ $unit }}).
                        </li>
                    @endif
                </ul>

                <div class="row">
                    <div class="col-lg-6">
                        <h5>¿Cómo se descuenta?</h5>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Origen</th>
                                        <th>Producto</th>
                                        <th>Regla</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($rules as $rule)
                                        <tr>
                                            <td>{{ $rule->source }}</td>
                                            <td>{{ $rule->name }}</td>
                                            <td>
                                                {{ $rule->rule }}
                                                @if($rule->warning)
                                                    <div class="small text-danger">{{ $rule->warning }}</div>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="3" class="text-center text-muted">
                                                Ninguna venta descuenta este ítem: no está vinculado a productos ni en fichas.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <h5>¿Qué ventas lo consumieron?</h5>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Producto vendido</th>
                                        <th class="text-right">Unidades</th>
                                        <th class="text-right">Descontado</th>
                                        <th class="text-right">Por unidad</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($consumption as $line)
                                        <tr>
                                            <td>{{ $line->name }}</td>
                                            <td class="text-right">{{ $line->units !== null ? $qty($line->units) : '-' }}</td>
                                            <td class="text-right">{{ $qty($line->discounted) }} {{ $unit }}</td>
                                            <td class="text-right">{{ $line->per_unit !== null ? $qty($line->per_unit) . ' ' . $unit : '-' }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-muted">Sin ventas en este rango.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <h5 class="mt-3">Kardex</h5>
                <div class="alert alert-info py-2 small mb-2">
                    <i class="fas fa-ruler mr-1"></i>
                    Cantidades y saldos en <strong>{{ $unitName }} ({{ $unit }})</strong>, la unidad base del producto.
                    @if($bigUnit)
                        Debajo se muestra el equivalente en {{ $bigUnit->name }}:
                        <strong>1 {{ $bigUnit->abbreviation }} = {{ $qty($bigUnit->factor) }} {{ $unit }}</strong>
                        (ej. {{ $qty(1500) }} {{ $unit }} = {{ $inBig(1500) }}).
                    @endif
                    El punto separa miles y la coma decimales.
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Movimiento</th>
                                <th>Documento</th>
                                <th>Detalle</th>
                                <th class="text-right">Cantidad ({{ $unit }})</th>
                                <th class="text-right">Costo por {{ $unit }}</th>
                                <th class="text-right">Saldo ({{ $unit }})</th>
                                <th>Registrado por</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($movements as $movement)
                                <tr wire:key="trace-mov-{{ $movement->id }}"
                                    class="{{ $diagnosis->negative_since?->id === $movement->id ? 'table-danger' : '' }}">
                                    <td class="text-nowrap">{{ $movement->created_at->format('d/m/Y H:i') }}</td>
                                    <td>{{ $movement->type_label }}</td>
                                    <td class="text-nowrap">{{ $movement->document }}</td>
                                    <td>
                                        {{ $movement->description }}
                                        @if($movement->warning)
                                            <span class="badge badge-warning">{{ $movement->warning }}</span>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap {{ $movement->quantity < 0 ? 'text-danger' : 'text-success' }}">
                                        {{ $signed($movement->quantity) }} {{ $unit }}
                                        @if($bigUnit)
                                            <div class="small text-muted">{{ $inBig($movement->quantity, true) }}</div>
                                        @endif
                                    </td>
                                    <td class="text-right text-nowrap">{{ $movement->unit_cost !== null ? '$' . number_format($movement->unit_cost, 2) . ' / ' . $unit : '-' }}</td>
                                    <td class="text-right text-nowrap font-weight-bold {{ $movement->balance_after < 0 ? 'text-danger' : '' }}">
                                        {{ $qty($movement->balance_after) }} {{ $unit }}
                                        @if($bigUnit)
                                            <div class="small text-muted font-weight-normal">{{ $inBig($movement->balance_after) }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $movement->createdBy->name ?? 'Sistema' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted">Sin movimientos en este rango.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $movements->links(data: ['scrollTo' => false]) }}

            </div>
    @endif
            </div>
        </div>
    </div>

</div>

@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('open-trace-modal', () => {
            $('#modal-trace').modal('show');
        });
    });

    document.addEventListener('livewire:initialized', () => {
        // Enlace directo con ?item=ID: abre el detalle al cargar la página.
        if (@js((bool) $selectedItem)) {
            $('#modal-trace').modal('show');
        }

        $(document).on('hidden.bs.modal', '#modal-trace', () => {
            @this.call('closeItem');
        });
    });
</script>
@endpush
