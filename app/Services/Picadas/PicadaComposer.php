<?php

namespace App\Services\Picadas;

use App\Models\InventoryItem;
use App\Models\OrderDetail;
use App\Models\PicadaComponent;
use App\Models\Product;
use App\Services\Inventory\SalesInventorySync;
use Illuminate\Support\Facades\DB;

/**
 * Arma picadas a la medida: parte de la ficha técnica del producto, aplica lo
 * que pidió el cliente y recalcula el valor.
 *
 * Una "selección" es lo que pidió el cliente por unidad de picada:
 *   qty   => [inventory_item_id => cantidad digitada]   (0 = se quita)
 *   swaps => [inventory_item_id quitado => inventory_item_id que lo reemplaza]
 *   parts => [inventory_item_id => [porción => inventory_item_id que la reemplaza, o 0 si sólo se quita]]
 * "parts" es para los que traen varias porciones (2 longanizas, 2 de rellena):
 * cada una se quita o se cambia por separado.
 * La cantidad del reemplazo no viaja en la selección: siempre se calcula aquí.
 */
class PicadaComposer
{
    /** El ajuste de precio se redondea a este múltiplo (pesos). */
    const PRICE_ROUNDING = 100;

    /** Lo que se sirve por peso se aumenta o disminuye de a este valor (pesos). */
    const VALUE_STEP = 1000;

    const MAX_QUANTITY = 99999;

    const TOLERANCE = 0.00005;

    public function isCustomizable(?Product $product): bool
    {
        return $product
            && $product->is_picada
            && !$product->inventory_item_id
            && $product->recipeIngredients()->exists();
    }

    /**
     * Componentes disponibles para un producto, por inventory_item_id: los de
     * su ficha técnica y los demás componentes activos (con base 0).
     *
     * Un componente inactivo es "fijo": tiene valor (cuenta en la revisión de
     * precios) pero en la picada no se quita, no se cambia ni se ofrece como
     * reemplazo (p. ej. el hueso de cerdo).
     */
    public function catalog(Product $product): array
    {
        $components = PicadaComponent::query()
            ->with('inventoryItem.itemUnits', 'unit')
            ->orderBy('name')
            ->get()
            ->keyBy('inventory_item_id');

        $catalog = [];

        $recipe = $product->recipeIngredients()
            ->with('inventoryItem.itemUnits', 'unit')
            ->orderBy('id')
            ->get();

        foreach ($recipe as $line) {
            $component = $components->get($line->inventory_item_id);

            $base = $component
                ? $this->convert($line->inventoryItem, $line->quantity, $line->unit_id, $component->unit_id)
                : null;

            // Sin valor configurado (o con una unidad que no se puede convertir)
            // el componente se muestra, pero no se puede modificar.
            $catalog[$line->inventory_item_id] = $base === null
                ? $this->entry($line->inventoryItem->name, $line->unit, $line->quantity, null, 1)
                : $this->entry($component->name, $component->unit, $base, $component->unit_value, $component->step, !$component->is_active, $component->portion_quantity);
        }

        foreach ($components->where('is_active', true) as $itemId => $component) {
            $catalog[$itemId] ??= $this->entry($component->name, $component->unit, 0, $component->unit_value, $component->step);
        }

        return $catalog;
    }

    /**
     * Contenido y precio de la picada según la selección. Nunca confía en
     * cantidades de reemplazo ni valores calculados en el navegador.
     */
    public function calculate(Product $product, array $selection): array
    {
        $qty = is_array($selection['qty'] ?? null) ? $selection['qty'] : [];
        $swaps = is_array($selection['swaps'] ?? null) ? $selection['swaps'] : [];
        $allParts = is_array($selection['parts'] ?? null) ? $selection['parts'] : [];

        $lines = [];

        foreach ($this->catalog($product) as $itemId => $entry) {
            $own = $entry['base'];

            if (!$entry['locked'] && is_numeric($qty[$itemId] ?? null)) {
                // Lo que entra sólo como reemplazo puede quedar por debajo de la
                // equivalencia (p. ej. 1 arepa en vez de 2); el tope se aplica abajo.
                $min = $entry['base'] > 0 ? 0 : -self::MAX_QUANTITY;
                $own = round(min(self::MAX_QUANTITY, max($min, (float) $qty[$itemId])), 4);
            }

            $parts = [];

            if ($entry['portions'] > 1) {
                $chosen = is_array($allParts[$itemId] ?? null) ? $allParts[$itemId] : [];
                [$parts, $own] = $this->resolveParts($entry, $own, $chosen, (int) (is_numeric($swaps[$itemId] ?? null) ? $swaps[$itemId] : 0));
            }

            $lines[$itemId] = $entry + [
                'own' => $own,
                'quantity' => $own,
                'removed' => $entry['base'] > 0 && $own <= 0,
                'min_own' => 0,
                'parts' => $parts,
                'removed_quantity' => round(count($parts) * $entry['portion'], 4),
                'swaps' => [],
            ];
        }

        $validSwaps = [];
        $received = [];

        foreach (array_keys($lines) as $from) {
            $line = $lines[$from];

            if ($line['locked'] || $line['base'] <= 0) {
                continue;
            }

            // Qué entra por lo que se quitó: por porciones, o el componente completo
            if ($line['portions'] > 1) {
                foreach ($line['parts'] as $i => $to) {
                    $lines[$from]['parts'][$i] = $this->canReceive($lines, $from, $to) ? $to : 0;
                }

                $groups = [];

                foreach ($lines[$from]['parts'] as $i => $to) {
                    $groups[$to][] = $i;
                }
            } elseif ($line['removed']) {
                $to = is_numeric($swaps[$from] ?? null) ? (int) $swaps[$from] : 0;
                $to = $this->canReceive($lines, $from, $to) ? $to : 0;
                $groups = [$to => null];

                if ($to) {
                    $validSwaps[$from] = $to;
                }
            } else {
                continue;
            }

            foreach ($groups as $to => $indexes) {
                $quantity = $indexes === null ? $line['base'] : round(count($indexes) * $line['portion'], 4);
                $added = $to ? $this->equivalence(['base' => $quantity] + $line, $lines[$to]) : 0.0;

                if ($to) {
                    $lines[$to]['quantity'] = round($lines[$to]['quantity'] + $added, 4);
                    $received[$to] = true;
                }

                $lines[$from]['swaps'][] = [
                    'to' => $to ?: null,
                    'count' => $indexes === null ? 1 : count($indexes),
                    'quantity' => $quantity,
                    'added' => $added,
                ] + ($indexes === null ? [] : ['parts' => $indexes]);
            }
        }

        // Un componente que la picada no lleva sólo entra como reemplazo de otro.
        foreach ($lines as $itemId => $line) {
            if ($line['base'] <= 0 && !isset($received[$itemId])) {
                unset($lines[$itemId]);
                continue;
            }

            if ($line['base'] <= 0) {
                // Se puede bajar lo que llegó por reemplazo, pero no a cero
                $added = $line['quantity'] - $line['own'];
                $keep = self::byValue($line['unit']) ? self::VALUE_STEP / $line['unit_value'] : $line['step'];
                $minOwn = round(-($added - min($added, $keep)), 4);
                $own = max($line['own'], $minOwn);

                $lines[$itemId]['min_own'] = $minOwn;
                $lines[$itemId]['own'] = $own;
                $lines[$itemId]['quantity'] = round($added + $own, 4);
            }
        }

        $delta = 0;
        $changed = false;

        foreach ($lines as $line) {
            $diff = $line['quantity'] - $line['base'];

            if (abs($diff) > self::TOLERANCE) {
                $changed = true;
                $delta += $diff * (float) $line['unit_value'];
            }
        }

        $basePrice = (float) $product->price;

        return [
            'lines' => $lines,
            'base_price' => $basePrice,
            'price' => max(0, $basePrice + self::roundMoney($delta)),
            'changed' => $changed,
            'empty' => collect($lines)->sum('quantity') <= 0,
            'selection' => [
                'qty' => collect($lines)
                    ->map(fn ($l) => round($l['own'] + $l['removed_quantity'], 4) - $l['base'])
                    ->filter(fn ($diff) => abs($diff) > self::TOLERANCE)
                    ->map(fn ($diff, $id) => round($lines[$id]['base'] + $diff, 4))
                    ->all(),
                'swaps' => $validSwaps,
                'parts' => collect($lines)->map(fn ($l) => $l['parts'])->filter()->all(),
            ],
            'modifications' => $this->describe(
                collect($lines)->map(fn ($l, $id) => [
                    'inventory_item_id' => $id,
                    'name' => $l['name'],
                    'unit' => $l['unit'],
                    'unit_value' => $l['unit_value'],
                    'base_quantity' => $l['base'],
                    'quantity' => $l['quantity'],
                    'swaps' => $l['swaps'],
                ])->values()->all()
            ),
        ];
    }

    /**
     * Porciones quitadas de un componente que trae varias, y lo que queda de él.
     * $own es la cantidad sin contar las porciones quitadas (más adicionales).
     * También entiende una selección sin porciones: en cero (se quitó completo)
     * o con unidades de menos.
     */
    private function resolveParts(array $entry, float $own, array $chosen, int $wholeSwap): array
    {
        $parts = [];

        for ($i = 0; $i < $entry['portions']; $i++) {
            if (isset($chosen[$i]) && is_numeric($chosen[$i])) {
                $parts[$i] = (int) $chosen[$i];
            }
        }

        $fill = 0;

        if ($own <= self::TOLERANCE) {
            $fill = $entry['portions'];
        } elseif (!self::byValue($entry['unit']) && $own < $entry['base']) {
            $less = ($entry['base'] - $own) / $entry['portion'];

            if (abs($less - round($less)) <= self::TOLERANCE) {
                $fill = (int) round($less);
                $own = $entry['base'];
            }
        }

        for ($i = $entry['portions'] - 1; $i >= 0 && $fill > 0; $i--) {
            if (!isset($parts[$i])) {
                $parts[$i] = $own <= self::TOLERANCE ? $wholeSwap : 0;
                $fill--;
            }
        }

        $left = round($own - count($parts) * $entry['portion'], 4);

        // Sin nada propio (todas quitadas, o lo que quedaba bajado a cero) sale completo
        if (count($parts) === $entry['portions'] || $left <= self::TOLERANCE) {
            for ($i = 0; $i < $entry['portions']; $i++) {
                $parts[$i] ??= 0;
            }

            $left = 0;
        }

        ksort($parts);

        return [$parts, (float) $left];
    }

    /**
     * Cantidad de $to que equivale en valor a lo que lleva $from. Por peso es
     * exacta; en unidades se redondea a la porción mínima que se puede servir.
     */
    public function equivalence(array $from, array $to): float
    {
        $exact = $from['base'] * $from['unit_value'] / $to['unit_value'];

        if (self::byValue($to['unit'])) {
            return round($exact, 4);
        }

        $precision = min(1, $to['step']);

        return round(max($precision, round($exact / $precision) * $precision), 4);
    }

    /** Calcula validando que la selección se pueda vender. */
    public function calculateOrFail(Product $product, array $selection): array
    {
        if (!$this->isCustomizable($product)) {
            throw new \InvalidArgumentException('Este producto no se puede armar.');
        }

        $result = $this->calculate($product, $selection);

        if ($result['empty']) {
            throw new \InvalidArgumentException('La picada no puede quedar vacía.');
        }

        return $result;
    }

    /**
     * Deja una línea de pedido con el contenido elegido: precio recalculado,
     * composición guardada e inventario descontado según lo que realmente sale.
     * Si la selección equivale al contenido normal, vuelve a ser la de carta.
     */
    public function apply(OrderDetail $detail, array $selection): void
    {
        $result = $this->calculateOrFail($detail->product, $selection);

        DB::transaction(function () use ($detail, $result) {
            $sync = new SalesInventorySync();
            $hadMovements = $sync->hasSaleMovements(OrderDetail::class, $detail->id);

            if ($hadMovements) {
                $sync->reverseAllForReference(OrderDetail::class, $detail->id);
            }

            $this->store($detail, $result);

            if ($hadMovements) {
                $sync->adjustProductStock($detail, (int) $detail->quantity);

                if (preg_match('/EMPAQUE=(\d+)/', $detail->comment ?? '', $matches)) {
                    $sync->syncLinePackaging($detail, (int) $matches[1]);
                }
            }
        });
    }

    /** Guarda composición y precio en la línea, sin tocar inventario. */
    public function store(OrderDetail $detail, array $result): void
    {
        $detail->components()->delete();

        if ($result['changed']) {
            foreach ($result['lines'] as $itemId => $line) {
                $detail->components()->create([
                    'inventory_item_id' => $itemId,
                    'unit_id' => $line['unit_id'],
                    'name' => $line['name'],
                    'base_quantity' => $line['base'],
                    'quantity' => $line['quantity'],
                    'unit_value' => $line['unit_value'],
                    // Completo en las columnas de siempre; por porciones, en swaps
                    'replaced_by_item_id' => $line['parts'] ? null : ($line['swaps'][0]['to'] ?? null),
                    'replaced_quantity' => $line['parts'] || empty($line['swaps'][0]['to']) ? null : $line['swaps'][0]['added'],
                    'swaps' => $line['parts'] ? $line['swaps'] : null,
                ]);
            }
        }

        $detail->update([
            'price' => $result['price'],
            'base_price' => $result['changed'] ? $result['base_price'] : null,
            'manual_price' => null,
            'subtotal' => $result['price'] * $detail->quantity,
        ]);

        $detail->unsetRelation('components');
    }

    /** Copia el contenido modificado de una línea a otra (repetir el producto). */
    public function copy(OrderDetail $from, OrderDetail $to): void
    {
        foreach ($from->components as $component) {
            $to->components()->create(
                $component->only(array_diff($component->getFillable(), ['order_detail_id']))
            );
        }

        $to->unsetRelation('components');
    }

    /** Selección con la que se armó una línea ya guardada, para reabrirla. */
    public function selectionFrom(OrderDetail $detail): array
    {
        $components = $detail->components;
        $groups = $components->mapWithKeys(fn ($c) => [(int) $c->inventory_item_id => $c->swapGroups()])->all();

        $qty = [];
        $swaps = [];
        $parts = [];

        foreach ($components as $component) {
            $itemId = (int) $component->inventory_item_id;
            $own = $component->quantity - self::received($groups, $itemId);

            foreach ($groups[$itemId] as $group) {
                if (isset($group['parts'])) {
                    $own += $group['quantity'];

                    foreach ($group['parts'] as $i) {
                        $parts[$itemId][$i] = (int) $group['to'];
                    }
                } elseif ($group['to']) {
                    $swaps[$itemId] = $group['to'];
                }
            }

            if (abs($own - $component->base_quantity) > self::TOLERANCE) {
                $qty[$itemId] = round($own, 4);
            }
        }

        return ['qty' => $qty, 'swaps' => $swaps, 'parts' => $parts];
    }

    /** Cantidad que le llegó a $itemId por reemplazos. $groups: swaps por componente. */
    public static function received(array $groups, int $itemId): float
    {
        return (float) collect($groups)->flatten(1)->where('to', $itemId)->sum('added');
    }

    /**
     * Texto corto de los cambios (factura, pantallas y cocina): qué se cambió
     * por qué y cuánto de más o de menos en pesos, sin gramos.
     */
    public function describe(array $components): array
    {
        $byItem = collect($components)->keyBy('inventory_item_id');
        $groups = $byItem->map(fn ($c) => $c['swaps'])->all();
        $lines = [];

        foreach ($components as $c) {
            // Salió completo por una sola cosa: sin cantidad. Si no, cuántas porciones
            $whole = $c['quantity'] <= 0 && count($c['swaps']) === 1;

            foreach ($c['swaps'] as $group) {
                $target = $group['to'] ? $byItem->get($group['to']) : null;

                $what = match (true) {
                    $whole => $c['name'],
                    self::byValue($c['unit']) => $group['count'] . ($group['count'] > 1 ? ' porciones de ' : ' porción de ') . $c['name'],
                    default => trim(self::formatQuantity($group['quantity'], '')) . ' ' . $c['name'],
                };

                $lines[] = 'SIN ' . $what . ($target ? ' x ' . $target['name'] : '');
            }
        }

        foreach ($components as $c) {
            // Lo que llegó por reemplazo y lo que se quitó ya quedó dicho en el "SIN"
            $diff = $c['quantity']
                - self::received($groups, (int) $c['inventory_item_id'])
                + collect($c['swaps'])->sum('quantity')
                - $c['base_quantity'];

            if ($c['quantity'] <= 0 || abs($diff) <= self::TOLERANCE * 10) {
                continue;
            }

            // Menos de lo que daba el cambio (1 arepa en vez de 2): basta el "SIN ... x ..."
            if ($c['base_quantity'] <= 0 && $diff < 0) {
                continue;
            }

            $amount = self::byValue($c['unit'])
                ? self::formatMoney(abs($diff) * $c['unit_value']) . ' de'
                : trim(self::formatQuantity(abs($diff), ''));

            $lines[] = ($diff > 0 ? '+ ' : '- ') . $amount . ' ' . $c['name'];
        }

        return $lines;
    }

    public static function formatQuantity(float $quantity, string $unit): string
    {
        if ($unit === 'g') {
            return number_format($quantity, 0, ',', '.') . ' g';
        }

        $number = number_format($quantity, 2, ',', '.');

        return rtrim(rtrim($number, '0'), ',') . ' ' . $unit;
    }

    public static function formatMoney(float $value): string
    {
        return '$' . number_format(self::roundMoney($value), 0, ',', '.');
    }

    public static function roundMoney(float $value): float
    {
        return round($value / self::PRICE_ROUNDING) * self::PRICE_ROUNDING;
    }

    /** Lo que se sirve por peso se pide en pesos; lo demás, por unidades. */
    public static function byValue(string $unit): bool
    {
        return $unit !== 'und';
    }

    /** Pesos de más o de menos sobre lo normal, sin contar reemplazos ni porciones quitadas. */
    public static function extraValue(array $line): float
    {
        return self::roundMoney(($line['own'] + $line['removed_quantity'] - $line['base']) * $line['unit_value']);
    }

    public static function unitLabel($unit): string
    {
        return match (mb_strtolower($unit->name)) {
            'gramo' => 'g',
            'unidad' => 'und',
            default => mb_strtolower($unit->abbreviation),
        };
    }

    private function entry(string $name, $unit, float $base, ?float $unitValue, float $step, bool $fixed = false, ?float $portion = null): array
    {
        $hasValue = $unitValue !== null && $unitValue > 0;
        $locked = !$hasValue || $fixed;

        // Porciones que se cambian por separado: lo que va por unidades, de a
        // una; por peso, según la porción configurada (rellena: 280 g). Sólo si
        // la cantidad de la ficha es exactamente 2 o más porciones.
        $portion = $portion > 0 ? $portion : (self::byValue(self::unitLabel($unit)) ? 0 : 1);
        $portions = !$locked && $portion > 0 ? $base / $portion : 0;
        $portions = $portions >= 2 - self::TOLERANCE && abs($portions - round($portions)) <= self::TOLERANCE ? (int) round($portions) : 0;

        return [
            'portions' => $portions,
            'portion' => $portions ? (float) $portion : 0.0,
            'name' => trim($name),
            'unit_id' => $unit->id,
            'unit' => self::unitLabel($unit),
            'base' => round($base, 4),
            'unit_value' => $hasValue ? $unitValue : null,
            'step' => $step > 0 ? $step : 1,
            'locked' => $locked,
            'fixed' => $hasValue && $fixed,
        ];
    }

    private function canReceive(array $lines, int $from, int $to): bool
    {
        return $from !== $to
            && isset($lines[$to])
            && !$lines[$to]['locked']
            && !$lines[$to]['removed'];
    }

    private function convert(InventoryItem $item, float $quantity, int $fromUnitId, int $toUnitId): ?float
    {
        try {
            $factor = $item->factorToBase($toUnitId);

            return $factor > 0 ? $quantity * $item->factorToBase($fromUnitId) / $factor : null;
        } catch (\InvalidArgumentException $e) {
            return null;
        }
    }
}
