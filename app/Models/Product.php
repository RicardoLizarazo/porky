<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'category_id',
        'inventory_item_id',
        'price',
        'description',
        'image',
        'packaging_cost',
        'allow_manual_price',
        'is_picada',
        'is_visible',
        'is_active',
    ];

    protected $casts = [
        'price' => 'float',
        'packaging_cost' => 'float',
        'allow_manual_price' => 'boolean',
        'is_picada' => 'boolean',
        'is_visible' => 'boolean',
        'is_active' => 'boolean',
    ];

    // Agregar appends para que los accessors estén disponibles
    protected $appends = ['image_url', 'product_info'];

    /*
    |--------------------------------------------------------------------------
    | RELACIONES
    |--------------------------------------------------------------------------
    */

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function inventoryItem()
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function recipeIngredients()
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    public function locations()
    {
        return $this->belongsToMany(Location::class)
            ->withPivot('is_available')
            ->withTimestamps();
    }

    public function orderDetails()
    {
        return $this->hasMany(OrderDetail::class);
    }

    public function kitchenStations()
    {
        return $this->belongsToMany(KitchenStation::class, 'kitchen_station_product');
    }


    public function rules()
    {
        return $this->belongsToMany(ProductRule::class,
            'product_rule_product'
        );
    }
    
    public function options()
    {
        return $this->hasMany(ProductOption::class)
                    ->where('active', true)
                    ->orderBy('sort_order');
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeVisible($query)
    {
        return $query->where('is_visible', true);
    }

    /*
    |--------------------------------------------------------------------------
    | LOGICA DE NEGOCIO
    |--------------------------------------------------------------------------
    */

    public function finalPrice(): float
    {
        return $this->price + ($this->packaging_cost ?? 0);
    }

    public function isAvailableInLocation($locationId): bool
    {
        return $this->locations()
            ->where('location_id', $locationId)
            ->wherePivot('is_available', true)
            ->exists();
    }

    /**
     * Costo del plato según su ficha técnica, calculado en caliente con el
     * costo promedio vigente de cada ingrediente (nunca se guarda, así que
     * sube solo cuando sube el costo de un ingrediente).
     */
    public function getRecipeCostAttribute(): float
    {
        return $this->recipeIngredients
            ->loadMissing('inventoryItem')
            ->sum(function (RecipeIngredient $line) {
                $factor = $line->inventoryItem->factorToBase($line->unit_id);

                return $line->inventoryItem->average_cost * $factor * $line->quantity;
            });
    }

    /**
     * Costo efectivo del producto: si está vinculado a un producto de
     * inventario de reventa, ese costo gana; si no, el de su receta; si no
     * tiene ninguno configurado, null (sin ficha cargada).
     */
    public function getEffectiveCostAttribute(): ?float
    {
        if ($this->inventory_item_id) {
            return $this->inventoryItem?->average_cost;
        }

        if ($this->recipeIngredients->isNotEmpty()) {
            return $this->recipe_cost;
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    public function getImageUrlAttribute()
    {
        if (empty($this->image)) {
            return asset('images/no-image.png');
        }
        
        return asset('storage/' . $this->image);
    }

    public function getProductInfoAttribute()
    {
        $codeHtml = !empty($this->code) 
            ? '<div class="text-muted small">' . e($this->code) . '</div>' 
            : '<div class="text-muted small">Sin código</div>';
        
        return '<div class="d-flex align-items-center">
                    <img src="' . $this->image_url . '" 
                         class="rounded mr-3" 
                         style="width:50px;height:50px;object-fit:cover;"
                         onerror="this.src=\'' . asset('images/no-image.png') . '\'">
                    <div>
                        <div class="font-weight-bold">' . e($this->name) . '</div>
                        ' . $codeHtml . '
                    </div>
                </div>';
    }

    /*
    |--------------------------------------------------------------------------
    | QUERY
    |--------------------------------------------------------------------------
    */
    
    public function newQuery()
    {
        $query = parent::newQuery();
        $query->select([
            'products.id',
            'products.name',
            'products.code',
            'products.category_id',
            'products.inventory_item_id',
            'products.price',
            'products.description',
            'products.image',
            'products.packaging_cost',
            'products.allow_manual_price',
            'products.is_picada',
            'products.is_visible',
            'products.is_active',
            'products.created_at',
            'products.updated_at'
        ]);
        return $query;
    }
}