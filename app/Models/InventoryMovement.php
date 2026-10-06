<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    const TYPE_PURCHASE_IN = 'purchase_in';
    const TYPE_PURCHASE_RETURN_OUT = 'purchase_return_out';
    const TYPE_PURCHASE_VOID_OUT = 'purchase_void_out';
    const TYPE_WASTE_OUT = 'waste_out';
    const TYPE_EMPLOYEE_CONSUMPTION_OUT = 'employee_consumption_out';
    const TYPE_ADJUSTMENT = 'adjustment';
    const TYPE_SALE_OUT = 'sale_out';
    const TYPE_SALE_REVERSAL_IN = 'sale_reversal_in';
    const TYPE_TRANSFORMATION_OUT = 'transformation_out';
    const TYPE_TRANSFORMATION_IN = 'transformation_in';
    const TYPE_TRANSFORMATION_REVERSAL_OUT = 'transformation_reversal_out';
    const TYPE_TRANSFORMATION_REVERSAL_IN = 'transformation_reversal_in';
    const TYPE_PRODUCTION_OUT = 'production_out';
    const TYPE_PRODUCTION_IN = 'production_in';
    const TYPE_PRODUCTION_REVERSAL_OUT = 'production_reversal_out';
    const TYPE_PRODUCTION_REVERSAL_IN = 'production_reversal_in';
    const TYPE_CONSUMPTION_OUT = 'consumption_out';
    const TYPE_COUNT_ADJUSTMENT = 'count_adjustment';

    public static array $types = [
        self::TYPE_PURCHASE_IN => 'Entrada por compra',
        self::TYPE_PURCHASE_RETURN_OUT => 'Devolución a proveedor',
        self::TYPE_PURCHASE_VOID_OUT => 'Anulación de compra',
        self::TYPE_WASTE_OUT => 'Merma',
        self::TYPE_EMPLOYEE_CONSUMPTION_OUT => 'Mercado de empleados',
        self::TYPE_ADJUSTMENT => 'Ajuste',
        self::TYPE_SALE_OUT => 'Salida por venta',
        self::TYPE_SALE_REVERSAL_IN => 'Reversión de venta',
        self::TYPE_TRANSFORMATION_OUT => 'Salida por desposte/merma',
        self::TYPE_TRANSFORMATION_IN => 'Entrada por desposte/merma',
        self::TYPE_TRANSFORMATION_REVERSAL_OUT => 'Anulación de desposte/merma (salida)',
        self::TYPE_TRANSFORMATION_REVERSAL_IN => 'Anulación de desposte/merma (entrada)',
        self::TYPE_PRODUCTION_OUT => 'Consumo por producción',
        self::TYPE_PRODUCTION_IN => 'Entrada por producción (tanda)',
        self::TYPE_PRODUCTION_REVERSAL_OUT => 'Anulación de tanda (salida)',
        self::TYPE_PRODUCTION_REVERSAL_IN => 'Anulación de tanda (entrada)',
        self::TYPE_CONSUMPTION_OUT => 'Consumo',
        self::TYPE_COUNT_ADJUSTMENT => 'Ajuste por conteo físico',
    ];

    protected $fillable = [
        'inventory_item_id',
        'type',
        'quantity',
        'unit_cost',
        'balance_after',
        'reason_note',
        'reference_id',
        'reference_type',
        'created_by',
    ];

    protected $casts = [
        'quantity' => 'float',
        'unit_cost' => 'float',
        'balance_after' => 'float',
    ];

    protected $appends = ['type_label'];

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getTypeLabelAttribute()
    {
        return self::$types[$this->type] ?? $this->type;
    }
}
