<?php

namespace App\Models;

use App\Services\Picadas\PicadaComposer;
use Illuminate\Database\Eloquent\Model;

class OrderDetail extends Model
{
    /*
    |--------------------------------------------------------------------------
    | CONFIGURACIÓN
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'quantity',
        'price',
        'base_price',
        'subtotal',
        'manual_price',
        'comment',
        'sent_to_kitchen'
    ];

    protected $casts = [
        'price'    => 'decimal:2',
        'base_price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'manual_price' => 'decimal:2',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELACIONES
    |--------------------------------------------------------------------------
    */

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // Contenido de una picada modificada (vacío si se vendió normal)
    public function components()
    {
        return $this->hasMany(OrderDetailComponent::class)->orderBy('id');
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESORES
    |--------------------------------------------------------------------------
    */

    public function getSubtotalFormattedAttribute()
    {
        return number_format($this->subtotal, 2);
    }

    /** Cambios hechos a la picada, en texto corto (factura, pantallas y cocina). */
    public function getModificationLinesAttribute(): array
    {
        return (new PicadaComposer())->describe($this->describableComponents());
    }

    private function describableComponents(): array
    {
        $this->loadMissing('components.unit');

        return $this->components->map(fn ($c) => [
            'inventory_item_id' => $c->inventory_item_id,
            'name' => $c->name,
            'unit' => PicadaComposer::unitLabel($c->unit),
            'unit_value' => (float) $c->unit_value,
            'base_quantity' => $c->base_quantity,
            'quantity' => $c->quantity,
            'replaced_by_item_id' => $c->replaced_by_item_id,
            'replaced_quantity' => $c->replaced_quantity,
        ])->all();
    }

    public function getTotalAttribute()
    {
        return $this->subtotal
            ?? ($this->price * $this->quantity);
    }
}