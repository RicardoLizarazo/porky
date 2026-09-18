<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryTransformation extends Model
{
    const TYPE_MERMA = 'merma';
    const TYPE_DESPOSTE = 'desposte';

    const REASON_CLEANING = 'limpieza';
    const REASON_DAMAGED = 'danado';
    const REASON_EXPIRED = 'vencido';
    const REASON_OTHER = 'otro';

    public static array $reasons = [
        self::REASON_CLEANING => 'Limpieza / alistamiento',
        self::REASON_DAMAGED => 'Producto dañado',
        self::REASON_EXPIRED => 'Producto vencido',
        self::REASON_OTHER => 'Otro',
    ];

    protected $fillable = [
        'type',
        'source_inventory_item_id',
        'source_quantity',
        'source_unit_cost',
        'total_cost',
        'purchase_id',
        'reason',
        'event_date',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'source_quantity' => 'float',
        'source_unit_cost' => 'float',
        'total_cost' => 'float',
        'event_date' => 'date',
    ];

    public function sourceItem()
    {
        return $this->belongsTo(InventoryItem::class, 'source_inventory_item_id');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function details()
    {
        return $this->hasMany(InventoryTransformationDetail::class, 'transformation_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Suma de valor asignado a las salidas — si queda por debajo de lo
     * pagado, es señal de que la compra/lote no fue bueno.
     */
    public function assignedValueTotal(): float
    {
        return (float) $this->details->sum(fn ($d) => $d->quantity * $d->assigned_value);
    }

    public function isBelowPaidValue(): bool
    {
        return $this->assignedValueTotal() < $this->total_cost;
    }
}
