@extends('adminlte::page')

@section('title', 'Medios de pago de domicilios')

@section('content_header')
<div class="container-fluid">

    <div class="row mb-2">
        <div class="col-sm-6">
            <h1 class="m-0 text-dark">
                <i class="fas fa-wallet mr-2"></i>
                Medios de pago de domicilios
            </h1>
        </div>
    </div> 
</div>
@stop

@section('content')

    <livewire:delivery-payment-methods />

@stop

@section('footer')
<div class="text-center small text-muted">
    <strong>Piqueteadero Porky de la 105</strong>
    — v2.0.0
</div>
@stop

@section('css')
    @vite(['resources/css/app.css'])
@stop

@section('js')
    @stack('script')
@stop