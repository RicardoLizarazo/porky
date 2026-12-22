<?php

namespace App\Services\Delivery;

use App\Models\DeliveryPaymentMethod;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Medios de pago de un domicilio. Los pagos (order_delivery_payments) son
 * los que valen; en el pedido quedan, para lo que ya los lee, un resumen en
 * payment_method ("Efectivo + Nequi") y el medio de mayor valor.
 */
class DeliveryPayments
{
    /**
     * Revisa y guarda los pagos. $lines: [['method_id' => id, 'amount' => valor], ...]
     * Deben sumar el total del pedido, sin medios repetidos ni valores en cero.
     *
     * @return string|null mensaje de error, o null si quedó guardado
     */
    public function save(Order $order, array $lines): ?string
    {
        $allowed = DeliveryPaymentMethod::optionsFor($order)->keyBy('id');
        $clean = [];

        foreach ($lines as $line) {
            $methodId = (int) ($line['method_id'] ?? 0);
            $amount = self::parseAmount($line['amount'] ?? 0);

            if (!$allowed->has($methodId)) {
                return 'Elige un medio de pago activo en cada línea.';
            }

            if ($amount <= 0) {
                return 'Cada medio de pago debe tener un valor mayor a cero.';
            }

            if (isset($clean[$methodId])) {
                return 'No repitas el mismo medio de pago: suma los valores en una sola línea.';
            }

            $clean[$methodId] = $amount;
        }

        if (!$clean) {
            return 'Agrega al menos un medio de pago.';
        }

        $total = round((float) $order->total, 2);
        $sum = round(array_sum($clean), 2);

        if (abs($sum - $total) > 0.009) {
            return 'Los pagos suman $' . self::money($sum) . ' y el pedido vale $' . self::money($total) . '.';
        }

        DB::transaction(function () use ($order, $clean) {
            $order->deliveryPayments()->delete();

            foreach ($clean as $methodId => $amount) {
                $order->deliveryPayments()->create([
                    'delivery_payment_method_id' => $methodId,
                    'amount' => $amount,
                ]);
            }

            $this->refreshSummary($order);
        });

        return null;
    }

    /** Un solo medio por el total (pedido nuevo o cambio rápido). */
    public function setSingle(Order $order, DeliveryPaymentMethod $method): void
    {
        DB::transaction(function () use ($order, $method) {
            $order->deliveryPayments()->delete();
            $order->deliveryPayments()->create([
                'delivery_payment_method_id' => $method->id,
                'amount' => (float) $order->total,
            ]);

            $this->refreshSummary($order);
        });
    }

    /**
     * Tras cambiar el total del pedido: con un solo medio, ese medio toma el
     * nuevo total. Con varios no se puede adivinar el reparto.
     *
     * @return string|null aviso si los pagos ya no suman el total
     */
    public function totalChanged(Order $order): ?string
    {
        $payments = $order->deliveryPayments()->get();

        if ($payments->count() === 1) {
            $payments->first()->update(['amount' => (float) $order->total]);
            return null;
        }

        $sum = (float) $payments->sum('amount');

        return $payments->count() > 1 && abs($sum - (float) $order->total) > 0.009
            ? 'El pedido tiene pago dividido que suma $' . self::money($sum) . ' y ahora vale $'
                . self::money($order->total) . '. Ajusta los medios de pago.'
            : null;
    }

    /** Resumen y medio principal del pedido según sus pagos. */
    public function refreshSummary(Order $order): void
    {
        $payments = $order->deliveryPayments()->with('method')->get();

        $order->update([
            'payment_method' => $payments->pluck('method.name')->implode(' + ') ?: null,
            'delivery_payment_method_id' => $payments->first()?->delivery_payment_method_id,
        ]);
    }

    /** Al renombrar un medio, el resumen de los pedidos que lo usan. */
    public function refreshSummariesFor(DeliveryPaymentMethod $method): void
    {
        DB::statement("
            UPDATE orders o
            JOIN (
                SELECT p.order_id,
                       GROUP_CONCAT(m.name ORDER BY p.amount DESC, p.id SEPARATOR ' + ') AS summary
                FROM order_delivery_payments p
                JOIN delivery_payment_methods m ON m.id = p.delivery_payment_method_id
                WHERE p.order_id IN (SELECT order_id FROM order_delivery_payments WHERE delivery_payment_method_id = ?)
                GROUP BY p.order_id
            ) x ON x.order_id = o.id
            SET o.payment_method = x.summary
        ", [$method->id]);
    }

    /** "20.000", "$20.000" o 20000 → 20000. */
    public static function parseAmount($value): float
    {
        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        return (float) preg_replace('/\D/', '', (string) $value);
    }

    public static function money($value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }
}
