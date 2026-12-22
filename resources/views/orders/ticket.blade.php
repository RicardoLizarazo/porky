@extends('print.thermal')

@section('title', 'Pedido #' . $order->id)

@section('content')
@php
    $address = $order->customer?->defaultAddress;
    $payments = $order->deliveryPayments;
    $delivered = (int) $order->status_id === \App\Models\Order::STATUS_DELIVERED;
@endphp

{{-- PEDIDO --}}
<div class="center">
    <span class="title">PEDIDO #{{ $order->id }}</span><br>
    @if($order->ordered_at)
        {{ $order->ordered_at->format('d/m/Y h:i A') }}
    @endif
    @if($order->status)
        <br><span class="small">{{ $order->status->name }}</span>
    @endif
</div>

<hr>

{{-- CLIENTE --}}
<div class="small">
    <strong>Cliente:</strong> {{ $order->customer?->name ?? 'Consumidor Final' }}<br>
    <strong>Dir:</strong> {{ $address?->address ?? '---' }}<br>
    @if($address?->reference)
        <strong>Ref:</strong> {{ $address->reference }}<br>
    @endif
    <strong>Tel:</strong> {{ $order->customer?->telephone ?? '---' }}
    @if($order->delivery)
        <br><strong>Domiciliario:</strong> {{ $order->delivery->name }}
    @endif
</div>

<hr>

{{-- PRODUCTOS --}}
@foreach($order->details as $item)
    <div>{{ $item->product_name }}</div>

    @foreach($item->modification_lines as $change)
        <div class="small indent">* {{ $change }}</div>
    @endforeach


    <div class="row">
        <span>{{ (float) $item->quantity }} x {{ number_format($item->price, 0, ',', '.') }}</span>
        <span>${{ number_format($item->subtotal, 0, ',', '.') }}</span>
    </div>
@endforeach

<hr>

{{-- RESUMEN --}}
<div class="row">
    <span>Subtotal</span>
    <span>${{ number_format($order->subtotal, 0, ',', '.') }}</span>
</div>

@if(($order->packaging_total ?? 0) > 0)
    <div class="row">
        <span>Empaque</span>
        <span>${{ number_format($order->packaging_total, 0, ',', '.') }}</span>
    </div>
@endif

@if(($order->delivery_cost ?? 0) > 0)
    <div class="row">
        <span>Domicilio</span>
        <span>${{ number_format($order->delivery_cost, 0, ',', '.') }}</span>
    </div>
@endif

<hr>

<div class="row big">
    <strong>TOTAL</strong>
    <strong>${{ number_format($order->total, 0, ',', '.') }}</strong>
</div>

{{-- MEDIOS DE PAGO: sólo cuando ya se registró con qué pagó (al entregarlo) --}}
@if($delivered && $payments->isNotEmpty())
    <hr>
    <div class="small"><strong>Pagado con:</strong></div>
    @foreach($payments as $payment)
        <div class="row small">
            <span>{{ $payment->method?->name }}</span>
            <span>${{ number_format($payment->amount, 0, ',', '.') }}</span>
        </div>
    @endforeach
@endif

<hr>

{{-- INDICACIONES / COMENTARIOS --}}
@if($order->indication)
    <div class="small">
        <strong>Indicaciones:</strong><br>
        {{ $order->indication }}
    </div>
    <hr>
@endif

@if($order->comment)
    <div class="small">
        <strong>Comentarios:</strong><br>
        {{ $order->comment }}
    </div>
    <hr>
@endif

{{-- QR --}}
<div class="center qr">
    {!! QrCode::size(80)->generate($order->id) !!}
</div>

<div class="center small">
    ¡GRACIAS POR SU COMPRA!<br>
    Vuelva pronto<br>
    <span style="font-size:9px;">Impreso {{ now()->format('d/m/Y h:i A') }}</span>
</div>

<br>
@endsection
