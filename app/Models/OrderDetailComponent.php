<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderDetailComponent extends Model
{
    protected $fillable = [
        'order_detail_id',
        'inventory_item_id',
        'unit_id',
        'name',
        'base_quantity',
        'quantity',
        'unit_value',
        'replaced_by_item_id',
        'replaced_quantity',
    ];

    protected $casts = [
        'base_quantity' => 'float',
        'quantity' => 'float',
        'unit_value' => 'float',
        'replaced_quantity' => 'float',
    ];

    public function orderDetail()
    {
        return $this->belongsTo(OrderDetail::class);
    }

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }
}
