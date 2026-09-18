<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransformationDetail extends Model
{
    protected $fillable = [
        'transformation_id',
        'output_inventory_item_id',
        'quantity',
        'assigned_value',
        'allocated_cost',
        'unit_cost',
    ];

    protected $casts = [
        'quantity' => 'float',
        'assigned_value' => 'float',
        'allocated_cost' => 'float',
        'unit_cost' => 'float',
    ];

    public function transformation()
    {
        return $this->belongsTo(InventoryTransformation::class, 'transformation_id');
    }

    public function outputItem()
    {
        return $this->belongsTo(InventoryItem::class, 'output_inventory_item_id');
    }
}
