@extends('adminlte::page')

@section('title', 'Componentes de picada')

@section('content_header')
    <div class="container-fluid">
        <h1 class="m-0 text-dark">
            <i class="fas fa-drumstick-bite mr-2"></i> Componentes de picada
        </h1>
    </div>
@stop

@section('content')
    <livewire:picada-components />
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
