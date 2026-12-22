{{-- Base para lo que se imprime en la térmica. El ancho del papel se cambia en
     .env con TICKET_PAPER_WIDTH (58 u 80, en mm); por defecto 58 mm, igual que
     la factura de mesa y el cierre de caja. --}}
@php
    $paper = in_array((int) config('pos.ticket_width'), [58, 80]) ? (int) config('pos.ticket_width') : 58;
    $content = $paper === 80 ? 72 : 54;
@endphp
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>@yield('title')</title>
<style>
@page {
    size: {{ $paper }}mm auto;
    margin: 1.5mm;
}

body {
    width: {{ $content }}mm;
    margin: 0 auto;
    padding: 0;
    font-family: monospace;
    font-size: {{ $paper === 80 ? 12 : 11 }}px;
    line-height: 1.2;
    color: #000;
    word-wrap: break-word;
}

.center { text-align: center; }
.right { text-align: right; }

.row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 4px;
}

.row > span:first-child { min-width: 0; }

.row > span:last-child {
    text-align: right;
    white-space: nowrap;
}

hr {
    border: none;
    border-top: 1px dashed #000;
    margin: 4px 0;
}

.title {
    font-size: {{ $paper === 80 ? 15 : 13 }}px;
    font-weight: bold;
}

.big { font-size: {{ $paper === 80 ? 15 : 13 }}px; }
.small { font-size: {{ $paper === 80 ? 11 : 10 }}px; }
.indent { padding-left: 8px; }
.logo { width: {{ $paper === 80 ? 120 : 95 }}px; max-width: 100%; }
.qr svg { width: 80px; height: 80px; }

@media screen {
    body { margin-top: 10px; padding: 6px; box-shadow: 0 0 0 1px #ddd; }
}
</style>
</head>
<body onload="window.print()">

<div class="center">
    <img src="{{ asset('vendor/adminlte/dist/img/logo.png') }}" class="logo" alt="">
</div>

<div class="center small">
    <strong>PIQUETEADERO PORKY DE LA 105</strong><br>
    Cra. 103F #139 - 20<br>
    Tel: 6812353 - 3118312457<br>
    NIT: 79869213-1
</div>

<hr>

@yield('content')

</body>
</html>
