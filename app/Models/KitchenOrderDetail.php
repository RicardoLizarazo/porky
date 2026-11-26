<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KitchenOrderDetail extends Model
{
    protected $fillable = [

        'kitchen_order_id',
        'order_detail_id',
        'kitchen_station_id',
        'product_name',
        'quantity',
        'price',
        'subtotal',
        'comment',
        'status',
        'ready_at'
    ];
    
    protected $casts = [
    'ready_at' => 'datetime',
    ];


    /** Cambios de una picada armada (token PICADA=[...] del comment). */
    public function getPicadaChangesAttribute(): array
    {
        return preg_match('/PICADA=\[(.*?)\]/s', $this->comment ?? '', $m)
            ? explode('; ', $m[1])
            : [];
    }

    /** El comment sin los cambios de la picada. */
    public function getPlainCommentAttribute(): string
    {
        return trim(preg_replace('/PICADA=\[.*?\]\|?/s', '', $this->comment ?? ''));
    }

    public function kitchenOrder()
    {
        return $this->belongsTo(
            KitchenOrder::class
        );
    }

    public function station()
    {
        return $this->belongsTo(
            KitchenStation::class,
            'kitchen_station_id'
        );
    }
    
    public function resolvedBy()
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

}
