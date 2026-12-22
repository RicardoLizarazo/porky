<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryWeekCount extends Model
{
    protected $fillable = [
        'inventory_week_id',
        'inventory_item_id',
        'system_quantity',
        'counted_quantity',
        'counted_unit_id',
        'counted_unit_quantity',
        'unit_cost',
        'counted_at',
        'counted_by',
    ];

    protected $casts = [
        'system_quantity' => 'float',
        'counted_quantity' => 'float',
        'counted_unit_quantity' => 'float',
        'unit_cost' => 'float',
        'counted_at' => 'datetime',
    ];

    public function week()
    {
        return $this->belongsTo(InventoryWeek::class, 'inventory_week_id');
    }

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function countedUnit()
    {
        return $this->belongsTo(Unit::class, 'counted_unit_id');
    }

    public function countedBy()
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    public function getDifferenceQuantityAttribute(): ?float
    {
        if ($this->counted_quantity === null) {
            return null;
        }

        return $this->counted_quantity - $this->system_quantity;
    }

    public function getDifferenceValueAttribute(): ?float
    {
        $diff = $this->difference_quantity;

        return $diff === null ? null : $diff * $this->unit_cost;
    }
}
