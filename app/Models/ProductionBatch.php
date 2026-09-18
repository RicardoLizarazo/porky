<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionBatch extends Model
{
    protected $fillable = [
        'output_inventory_item_id',
        'quantity_produced',
        'total_cost',
        'unit_cost',
        'batch_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'quantity_produced' => 'float',
        'total_cost' => 'float',
        'unit_cost' => 'float',
        'batch_date' => 'date',
    ];

    public function outputItem()
    {
        return $this->belongsTo(InventoryItem::class, 'output_inventory_item_id');
    }

    public function ingredients()
    {
        return $this->hasMany(ProductionBatchIngredient::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
