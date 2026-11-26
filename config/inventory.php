<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Descuento de inventario según el valor vendido
    |--------------------------------------------------------------------------
    | Productos de precio libre en los que, al cambiar el valor en el POS, los
    | gramos se calculan con una regla de 3 sobre ese valor en vez de usar la
    | cantidad fija de la ficha técnica. Sin cambio de valor (o con valor 0,
    | cortesía) se sigue usando la ficha técnica.
    |
    | product_id => inventory_item_id (insumo que se convierte), value (pesos) y
    | quantity (equivalente, en la unidad base del insumo).
    */
    'value_rules' => [

        // Rellena: $18.000 (una libra) = 500 g. Confirmado: $144.000 = 4.000 g
        12 => ['inventory_item_id' => 119, 'value' => 18000, 'quantity' => 500],

        // Chunchullo: $12.000 (una porción) = 160 g
        16 => ['inventory_item_id' => 28, 'value' => 12000, 'quantity' => 160],

    ],

];
