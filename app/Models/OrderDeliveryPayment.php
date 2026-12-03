<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Parte del pago de un domicilio: un medio y su valor. Un pedido pagado
 * mitad en efectivo y mitad por Nequi tiene dos.
 */
class OrderDeliveryPayment extends Model
{
    protected $fillable = [
        'order_id',
        'delivery_payment_method_id',
        'amount',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function method()
    {
        return $this->belongsTo(DeliveryPaymentMethod::class, 'delivery_payment_method_id');
    }
}
