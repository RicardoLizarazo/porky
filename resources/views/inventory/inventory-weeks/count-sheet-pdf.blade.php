<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    body {
        font-family: sans-serif;
        font-size: 11px;
        color: #000;
    }

    .center { text-align: center; }

    h1 { font-size: 16px; margin-bottom: 2px; }
    h2 { font-size: 12px; margin-top: 18px; margin-bottom: 4px; background: #eee; padding: 3px 6px; }

    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
    }

    th, td {
        border: 1px solid #999;
        padding: 5px 6px;
        text-align: left;
    }

    th { background: #f2f2f2; }

    .col-count { width: 120px; }
</style>
</head>
<body>

<div class="center">
    <h1>PIQUETEADERO PORKY DE LA 105</h1>
    Planilla de Conteo Físico de Inventario<br>
    Semana: {{ $week->start_date->format('d/m/Y') }} — {{ $week->end_date->format('d/m/Y') }}
</div>

@foreach($itemsByType as $typeLabel => $items)
    <h2>{{ $typeLabel }}</h2>
    <table>
        <thead>
            <tr>
                <th>Producto</th>
                <th>Unidad</th>
                <th class="col-count">Cantidad contada</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td>{{ $item->name }}</td>
                    <td>{{ $item->baseUnit->abbreviation ?? '' }}</td>
                    <td>&nbsp;</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endforeach

<p>Contado por: _______________________________ &nbsp;&nbsp;&nbsp; Fecha: ______________</p>

</body>
</html>
