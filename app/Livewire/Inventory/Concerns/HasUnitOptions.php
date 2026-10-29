<?php

namespace App\Livewire\Inventory\Concerns;

trait HasUnitOptions
{
    /**
     * Unidades válidas para un producto (su unidad base + las alternas
     * configuradas en su ficha), listas para un <select> — mismo patrón ya
     * usado en Compras y en la ficha de producción por tanda.
     */
    public function unitOptionsFor($itemId, $itemsCollection): array
    {
        $item = collect($itemsCollection)->firstWhere('id', (int) $itemId);

        if (!$item) {
            return [];
        }

        $options = [
            ['id' => $item->base_unit_id, 'label' => $item->baseUnit->name . ' (' . $item->baseUnit->abbreviation . ')'],
        ];

        foreach ($item->itemUnits as $itemUnit) {
            $options[] = [
                'id' => $itemUnit->unit_id,
                'label' => $itemUnit->unit->name . ' (' . $itemUnit->unit->abbreviation . ')',
            ];
        }

        return $options;
    }

    /**
     * Convierte una cantidad digitada en la unidad elegida a la unidad base
     * del producto — el resto del sistema (stock, costo promedio, servicios
     * de transformación/producción) siempre opera en la unidad base; esto
     * evita que el usuario tenga que hacer esa conversión a mano.
     */
    public function toBaseQuantity($itemId, $itemsCollection, $unitId, $quantity): float
    {
        $item = collect($itemsCollection)->firstWhere('id', (int) $itemId);

        if (!$item || !$unitId || $quantity === '' || $quantity === null) {
            return 0;
        }

        try {
            return (float) $quantity * $item->factorToBase((int) $unitId);
        } catch (\InvalidArgumentException $e) {
            return 0;
        }
    }
}
