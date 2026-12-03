<?php

return [

    /*
    |--------------------------------------------------------------------------
    | PIN de autorización para quitar productos ya enviados a cocina
    |--------------------------------------------------------------------------
    | Independiente de cualquier contraseña de usuario. Cámbialo editando
    | PRODUCT_REMOVAL_PIN en el archivo .env — no requiere tocar código
    | ni la base de datos.
    */

    'removal_pin' => env('PRODUCT_REMOVAL_PIN', '0000'),

    /*
    |--------------------------------------------------------------------------
    | Ancho del papel de la impresora térmica (mm) para domicilios
    |--------------------------------------------------------------------------
    | 58 u 80. Lo usan el tiquete de domicilio y el cierre del día de
    | domicilios (resources/views/print/thermal.blade.php).
    */

    'ticket_width' => (int) env('TICKET_PAPER_WIDTH', 58),

];
