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
        'swaps',
    ];

    protected $casts = [
        'base_quantity' => 'float',
        'quantity' => 'float',
        'unit_value' => 'float',
        'replaced_quantity' => 'float',
        'swaps' => 'array',
    ];

    /**
     * Lo que se quitó de este componente, agrupado por reemplazo:
     * [['to' => item o null, 'count' => porciones, 'quantity' => quitada, 'added' => lo que entró], ...]
     *
     * Los que traen varias porciones lo guardan en "swaps" (con "parts", cuáles
     * porciones); los demás, completos en replaced_by_item_id.
     */
    public function swapGroups(): array
    {
        if ($this->swaps) {
            return $this->swaps;
        }

        if ($this->base_quantity <= 0 || $this->quantity > 0) {
            return [];
        }

        return [[
            'to' => $this->replaced_by_item_id ? (int) $this->replaced_by_item_id : null,
            'count' => 1,
            'quantity' => $this->base_quantity,
            'added' => (float) $this->replaced_quantity,
        ]];
    }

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
