<?php

namespace App\Http\Controllers;

use App\Services\Reports\DeliveryReports;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Cierre del día de domicilios, en formato para la impresora térmica.
 */
class DeliveryCloseController extends Controller
{
    public function print(Request $request)
    {
        abort_unless(
            $request->user()?->can('orders.view') || $request->user()?->can('reports.delivery'),
            403,
            'No tienes permiso para imprimir el cierre de domicilios.'
        );

        $request->validate(['date' => 'nullable|date_format:Y-m-d']);

        $day = $request->filled('date') ? Carbon::parse($request->date) : now();

        $close = (new DeliveryReports($day->copy()->startOfDay(), $day->copy()->endOfDay()))->dayClose();

        return view('print.delivery-close', [
            'day' => $day,
            'close' => $close,
            'withList' => !$request->boolean('resumen'),
        ]);
    }
}
