@extends('adminlte::page')

@section('title', 'Cierre Semanal')

@section('content_header')
    <div class="container-fluid">
        <div class="row mb-2">
            <div class="col-sm-6">
                <h1 class="m-0 text-dark">
                    <i class="fas fa-calendar-check mr-2"></i> Cierre Semanal
                </h1>
            </div>
        </div>
    </div>
@stop

@section('content')
    <livewire:inventory.inventory-weeks></livewire:inventory.inventory-weeks>
@stop

@section('footer')
    <div class="text-center small text-muted">
        <strong>Piqueteadero Porky de la 105</strong> — v2.0.0 <br>
        &copy; {{ date('Y') }} Todos los derechos reservados.
    </div>
@stop

@section('css')
    @vite(['resources/css/app.css'])
@stop

@section('js')
    @stack('script')
@stop
