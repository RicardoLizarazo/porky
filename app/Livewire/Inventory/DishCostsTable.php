<?php

namespace App\Livewire\Inventory;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

class DishCostsTable extends DataTableComponent
{
    protected $model = Product::class;

    public function configure(): void
    {
        $this->setPrimaryKey('id')
            ->setDefaultSort('pending_occurrences', 'desc')
            ->setPerPage(25)
            ->setSearchEnabled();
    }

    public function columns(): array
    {
        return [
            Column::make("Producto", "name")
                ->searchable()
                ->sortable(),

            Column::make("Categoría")
                ->label(fn($row) => e($row->category->name ?? '-')),

            Column::make("Ficha")
                ->label(fn($row) => $this->statusBadge($row))
                ->html(),

            Column::make("Costo")
                ->label(fn($row) => $row->effective_cost !== null
                    ? '$' . number_format($row->effective_cost, 2)
                    : '<span class="text-muted">-</span>')
                ->html(),

            Column::make("Precio", "price")
                ->sortable()
                ->format(fn($value) => '$' . number_format($value, 2)),

            Column::make("Margen")
                ->label(fn($row) => $this->marginLabel($row))
                ->html(),
        ];
    }

    public function builder(): Builder
    {
        return Product::query()
            ->select('products.*')
            ->selectRaw('COALESCE(isi.occurrences, 0) as pending_occurrences')
            ->leftJoin('inventory_sync_issues as isi', function ($join) {
                $join->on('isi.product_id', '=', 'products.id')
                    ->whereNull('isi.resolved_at');
            })
            ->where('products.is_active', true)
            ->with('category', 'inventoryItem', 'recipeIngredients.inventoryItem.itemUnits');
    }

    private function statusBadge(Product $row): string
    {
        if ($row->inventory_item_id) {
            return '<span class="badge badge-info">Reventa vinculada</span>';
        }

        if ($row->recipeIngredients->isNotEmpty()) {
            return '<span class="badge badge-success">Receta cargada</span>';
        }

        return '<span class="badge badge-warning">Pendiente</span>';
    }

    private function marginLabel(Product $row): string
    {
        if ($row->effective_cost === null) {
            return '<span class="text-muted">-</span>';
        }

        $marginValue = $row->price - $row->effective_cost;
        $marginPercent = $row->price > 0 ? ($marginValue / $row->price) * 100 : 0;

        $class = $marginValue >= 0 ? 'text-success' : 'text-danger';

        return '<span class="' . $class . '">$' . number_format($marginValue, 2)
            . ' (' . number_format($marginPercent, 1) . '%)</span>';
    }
}
