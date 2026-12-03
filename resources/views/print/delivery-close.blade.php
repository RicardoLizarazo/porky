@extends('print.thermal')

@section('title', 'Cierre domicilios ' . $day->format('d/m/Y'))

@php
    $money = fn ($v) => '$' . number_format($v, 0, ',', '.');
@endphp

@section('content')
<div class="center">
    <span class="title">CIERRE DE DOMICILIOS</span><br>
    {{ ucfirst($day->locale('es')->translatedFormat('l d/m/Y')) }}
</div>

<hr>

<div class="row big">
    <strong>Entregados</strong>
    <strong>{{ $close['orders'] }}</strong>
</div>
<div class="row big">
    <strong>TOTAL VENDIDO</strong>
    <strong>{{ $money($close['total']) }}</strong>
</div>
<div class="row small">
    <span>Incluye domicilios</span>
    <span>{{ $money($close['delivery_cost']) }}</span>
</div>
@if($close['packaging'] > 0)
    <div class="row small">
        <span>Incluye empaques</span>
        <span>{{ $money($close['packaging']) }}</span>
    </div>
@endif
@if($close['modified'] > 0)
    <div class="row small">
        <span>Picadas modificadas</span>
        <span>{{ (float) $close['modified'] }}</span>
    </div>
@endif

<hr>

{{-- MEDIOS DE PAGO --}}
<div><strong>MEDIOS DE PAGO</strong></div>
@forelse($close['methods'] as $method)
    <div class="row">
        <span>{{ $method['name'] }} ({{ $method['orders'] }})</span>
        <span>{{ $money($method['total']) }}</span>
    </div>
@empty
    <div class="small">Sin pagos</div>
@endforelse
@if($close['split'] > 0)
    <div class="small">* {{ $close['split'] }} pedido(s) con pago dividido: suman en cada medio su valor.</div>
@endif

<hr>

{{-- DOMICILIARIOS --}}
@if($close['drivers'])
    <div><strong>DOMICILIARIOS</strong></div>
    @foreach($close['drivers'] as $driver)
        <div class="row">
            <span>{{ $driver['name'] }} ({{ $driver['orders'] }})</span>
            <span>{{ $money($driver['total']) }}</span>
        </div>
        @if($driver['cash'] > 0)
            <div class="row small indent">
                <span>Efectivo a entregar</span>
                <span>{{ $money($driver['cash']) }}</span>
            </div>
        @endif
    @endforeach
    <hr>
@endif

{{-- NO ENTREGADOS --}}
@if($close['cancelled']['orders'] > 0)
    <div class="row">
        <span>Cancelados ({{ $close['cancelled']['orders'] }})</span>
        <span>{{ $money($close['cancelled']['total']) }}</span>
    </div>
@endif

@if($close['open'])
    <div><strong>SIN ENTREGAR ({{ count($close['open']) }})</strong></div>
    @foreach($close['open'] as $order)
        <div class="row small">
            <span>#{{ $order['id'] }} {{ $order['time'] }} {{ $order['status'] }}</span>
            <span>{{ $money($order['total']) }}</span>
        </div>
    @endforeach
@endif

@if($close['cancelled']['orders'] > 0 || $close['open'])
    <hr>
@endif

{{-- DETALLE --}}
@if($withList && $close['list'])
    <div><strong>PEDIDOS ENTREGADOS</strong></div>
    @foreach($close['list'] as $order)
        <div class="row small">
            <span>#{{ $order['id'] }} {{ $order['time'] }} {{ $order['payment'] }}</span>
            <span>{{ $money($order['total']) }}</span>
        </div>
    @endforeach
    <hr>
@endif

<div class="center small">
    Impreso {{ now()->format('d/m/Y h:i A') }}<br>
    por {{ auth()->user()?->name }}
</div>

<br><br>
<div class="center small">
    ______________________<br>
    Firma
</div>
<br>
@endsection
