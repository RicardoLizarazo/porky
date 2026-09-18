<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BatchRecipeIngredient extends Model
{
    protected $fillable = [
        'output_inventory_item_id',
        'ingredient_inventory_item_id',
        'unit_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'float',
    ];

    public function outputItem()
    {
        return $this->belongsTo(InventoryItem::class, 'output_inventory_item_id');
    }

    public function ingredientItem()
    {
        return $this->belongsTo(InventoryItem::class, 'ingredient_inventory_item_id');
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }
}
