<?php

namespace App\Livewire;

use App\Models\Product;
use App\Services\Picadas\PicadaComposer;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Modal para armar una picada. Es el mismo en mesas y en domicilios: se abre
 * con "abrir-picada" y al confirmar emite "picada-armada" con la selección;
 * la pantalla que lo usa es la que la guarda (y la vuelve a calcular).
 */
class PicadaBuilder extends Component
{
    #[Locked]
    public bool $open = false;

    #[Locked]
    public ?int $productId = null;

    // Identifica la línea que se está armando en la pantalla que abrió el modal
    #[Locked]
    public ?string $ref = null;

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public array $qty = [];

    #[Locked]
    public array $swaps = [];

    // Porciones quitadas de lo que trae varias: [componente => [porción => reemplazo o 0]]
    #[Locked]
    public array $parts = [];

    #[On('abrir-picada')]
    public function openBuilder($productId, $ref = null, $selection = [], $notice = null): void
    {
        abort_unless(Auth::guard('web')->check(), 403);

        $product = Product::findOrFail($productId);

        if (!(new PicadaComposer())->isCustomizable($product)) {
            $this->dispatch('picada-error', message: 'Este producto no tiene ficha técnica para armarlo.');
            return;
        }

        $this->productId = $product->id;
        $this->ref = $ref === null ? null : (string) $ref;
        $this->notice = $notice;
        $this->qty = (array) ($selection['qty'] ?? []);
        $this->swaps = (array) ($selection['swaps'] ?? []);
        $this->parts = (array) ($selection['parts'] ?? []);
        $this->open = true;
        $this->normalize();
    }

    /** Suma o resta a lo propio de un componente: pesos si va por peso, o unidades. */
    public function step($itemId, $direction): void
    {
        $line = $this->result()['lines'][$itemId] ?? null;

        if (!$line || $line['locked']) {
            return;
        }

        $sign = $direction > 0 ? 1 : -1;

        if (PicadaComposer::byValue($line['unit'])) {
            $this->setExtra((int) $itemId, $line, PicadaComposer::extraValue($line) + $sign * PicadaComposer::VALUE_STEP);
            return;
        }

        // Sumar una unidad cuando hay otra quitada sin cambio es devolver esa
        $onlyRemoved = array_keys($line['parts'], 0, true);

        if ($sign > 0 && $onlyRemoved) {
            $this->restorePart($itemId, end($onlyRemoved));
            return;
        }

        $this->setOwn((int) $itemId, $line['own'] + $sign * $line['step']);
    }

    /** Valor adicional digitado en pesos ("2.000"; negativo si quiere menos). */
    public function setValue($itemId, $value): void
    {
        $line = $this->result()['lines'][$itemId] ?? null;

        if (!$line || $line['locked'] || !PicadaComposer::byValue($line['unit'])) {
            return;
        }

        $pesos = (float) preg_replace('/\D/', '', (string) $value);
        $negative = preg_match('/^\s*[-−]/u', (string) $value);

        $this->setExtra((int) $itemId, $line, $negative ? -$pesos : $pesos);
    }

    /** Cantidad total digitada; lo que llegó por reemplazos no se puede bajar. */
    public function setQuantity($itemId, $value): void
    {
        $line = $this->result()['lines'][$itemId] ?? null;

        if (!$line || $line['locked'] || !is_numeric($value)) {
            return;
        }

        $fromSwaps = $line['quantity'] - $line['own'];

        $this->setOwn((int) $itemId, (float) $value - $fromSwaps);
    }

    public function removeComponent($itemId): void
    {
        $this->setOwn((int) $itemId, 0);
    }

    public function restoreComponent($itemId): void
    {
        unset($this->qty[$itemId], $this->swaps[$itemId], $this->parts[$itemId]);
    }

    /** Quita una de las porciones (una de las 2 longanizas). */
    public function removePart($itemId, $part): void
    {
        $this->parts[(int) $itemId][(int) $part] = 0;
        $this->normalize();
    }

    public function restorePart($itemId, $part): void
    {
        unset($this->parts[(int) $itemId][(int) $part]);
        $this->normalize();
    }

    /** Elige (o quita, si ya estaba elegido) el reemplazo de una porción. */
    public function swapPart($itemId, $part, $toId): void
    {
        if (!isset($this->parts[(int) $itemId][(int) $part])) {
            return;
        }

        $current = $this->parts[(int) $itemId][(int) $part];
        $this->parts[(int) $itemId][(int) $part] = $current == $toId ? 0 : (int) $toId;

        $this->normalize();
    }

    /** Elige (o quita, si ya estaba elegido) el reemplazo de un componente. */
    public function swap($fromId, $toId): void
    {
        if (($this->swaps[$fromId] ?? null) == $toId) {
            unset($this->swaps[$fromId]);
        } else {
            $this->swaps[(int) $fromId] = (int) $toId;
        }

        $this->normalize();
    }

    public function resetContent(): void
    {
        $this->qty = [];
        $this->swaps = [];
        $this->parts = [];
    }

    public function confirm(): void
    {
        $result = $this->result();

        if ($result['empty']) {
            return;
        }

        $this->dispatch(
            'picada-armada',
            productId: $this->productId,
            ref: $this->ref,
            selection: $result['selection'],
        );

        $this->close();
    }

    public function close(): void
    {
        $this->reset();
    }

    public function render()
    {
        if (!$this->open) {
            return view('picadas.builder', ['product' => null]);
        }

        $product = Product::find($this->productId);
        $composer = new PicadaComposer();
        $result = $composer->calculate($product, $this->selection());

        // Opciones de reemplazo con su equivalencia, para cada componente quitado
        // (o para cada porción, si trae varias)
        $options = [];
        $catalog = $composer->catalog($product);

        foreach ($result['lines'] as $itemId => $line) {
            if ($line['locked'] || (!$line['removed'] && !$line['parts'])) {
                continue;
            }

            $options[$itemId] = [];
            $quantity = $line['portions'] ? $line['portion'] : $line['base'];

            foreach ($catalog as $targetId => $target) {
                $targetRemoved = $result['lines'][$targetId]['removed'] ?? false;

                if ($targetId === $itemId || $target['locked'] || $targetRemoved) {
                    continue;
                }

                $added = $composer->equivalence(['base' => $quantity] + $line, $target);
                $difference = PicadaComposer::roundMoney(
                    $added * $target['unit_value'] - $quantity * $line['unit_value']
                );

                $options[$itemId][$targetId] = [
                    'name' => $target['name'],
                    'own' => $target['base'] > 0,
                    'detail' => (PicadaComposer::byValue($target['unit'])
                        ? 'Mismo valor'
                        : PicadaComposer::formatQuantity($added, $target['unit'])
                            . ($difference ? ' (' . ($difference > 0 ? '+' : '−') . PicadaComposer::formatMoney(abs($difference)) . ')' : '')),
                ];
            }

            // Primero lo que la picada ya lleva
            uasort($options[$itemId], fn ($a, $b) => [$b['own'], $a['name']] <=> [$a['own'], $b['name']]);
        }

        return view('picadas.builder', [
            'product' => $product,
            'result' => $result,
            'options' => $options,
        ]);
    }

    private function setExtra(int $itemId, array $line, float $pesos): void
    {
        $this->setOwn($itemId, $line['base'] - $line['removed_quantity'] + PicadaComposer::roundMoney($pesos) / $line['unit_value']);
    }

    private function setOwn(int $itemId, float $value): void
    {
        // Lo que entra sólo como reemplazo puede bajar de lo que dio el cambio
        $line = $this->result()['lines'][$itemId] ?? null;
        $min = $line && $line['base'] <= 0 ? $line['min_own'] : 0;

        // Las porciones quitadas se llevan aparte: aquí va lo que queda más ellas
        $value = max($min, round($value, 4));
        $this->qty[$itemId] = $value + ($line['removed_quantity'] ?? 0);

        // Si vuelve a tener contenido propio, deja de estar reemplazado
        if ($value > 0) {
            unset($this->swaps[$itemId]);
        }

        $this->normalize();
    }

    /** Descarta lo que ya no aplica (p. ej. un reemplazo por algo que se quitó). */
    private function normalize(): void
    {
        $selection = $this->result()['selection'];

        $this->qty = $selection['qty'];
        $this->swaps = $selection['swaps'];
        $this->parts = $selection['parts'];
    }

    private function selection(): array
    {
        return ['qty' => $this->qty, 'swaps' => $this->swaps, 'parts' => $this->parts];
    }

    private function result(): array
    {
        abort_unless($this->open && $this->productId, 404);

        return (new PicadaComposer())->calculate(Product::findOrFail($this->productId), $this->selection());
    }
}
