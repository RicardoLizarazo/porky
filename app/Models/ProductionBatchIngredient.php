<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionBatchIngredient extends Model
{
    protected $fillable = [
        'production_batch_id',
        'ingredient_inventory_item_id',
        'quantity_consumed',
        'unit_cost',
        'subtotal',
    ];

    protected $casts = [
        'quantity_consumed' => 'float',
        'unit_cost' => 'float',
        'subtotal' => 'float',
    ];

    public function batch()
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }

    public function ingredientItem()
    {
        return $this->belongsTo(InventoryItem::class, 'ingredient_inventory_item_id');
    }
}
