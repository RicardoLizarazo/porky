<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionBatch extends Model
{
    const STATUS_CONFIRMED = 'confirmed';
    const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'output_inventory_item_id',
        'quantity_produced',
        'total_cost',
        'unit_cost',
        'batch_date',
        'notes',
        'created_by',
        'status',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected $casts = [
        'quantity_produced' => 'float',
        'total_cost' => 'float',
        'unit_cost' => 'float',
        'batch_date' => 'date',
        'voided_at' => 'datetime',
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

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isVoided(): bool
    {
        return $this->status === self::STATUS_VOIDED;
    }
}
