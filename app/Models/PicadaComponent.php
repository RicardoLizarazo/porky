<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Componente con el que se pueden armar picadas y su valor de venta.
 */
class PicadaComponent extends Model
{
    use LogsActivity;

    protected $fillable = [
        'inventory_item_id',
        'unit_id',
        'name',
        'reference_quantity',
        'reference_value',
        'step',
        'portion_quantity',
        'is_active',
    ];

    protected $casts = [
        'reference_quantity' => 'float',
        'reference_value' => 'float',
        'step' => 'float',
        'portion_quantity' => 'float',
        'is_active' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('picada_component')
            ->dontSubmitEmptyLogs();
    }

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Valor en pesos de una unidad (gramo, unidad…) del componente. */
    public function getUnitValueAttribute(): float
    {
        return $this->reference_quantity > 0
            ? $this->reference_value / $this->reference_quantity
            : 0;
    }
}
