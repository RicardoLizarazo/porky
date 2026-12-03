<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Medio de pago con el que se cierra un pedido de domicilio (Efectivo, Nequi…).
 * El pedido guarda el id y, en orders.payment_method, el nombre.
 */
class DeliveryPaymentMethod extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('delivery_payment_method')
            ->dontSubmitEmptyLogs();
    }

    public function payments()
    {
        return $this->hasMany(OrderDeliveryPayment::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /** El que se asigna por defecto a un domicilio nuevo (el primero activo). */
    public static function default(): ?self
    {
        return static::active()->ordered()->first();
    }

    /** Opciones para elegir: las activas y, si no lo está, la que ya tiene el pedido. */
    public static function options(?int $currentId = null)
    {
        return static::query()
            ->where(fn ($q) => $q->where('is_active', true)->when($currentId, fn ($q) => $q->orWhere('id', $currentId)))
            ->ordered()
            ->get();
    }

    /** Opciones para un pedido: las activas y las que ya tiene sus pagos. */
    public static function optionsFor(?Order $order)
    {
        $current = $order ? $order->deliveryPayments()->pluck('delivery_payment_method_id')->all() : [];

        return static::query()
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $current ?: [0]))
            ->ordered()
            ->get();
    }
}
