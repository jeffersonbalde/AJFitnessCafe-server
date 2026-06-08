<?php

namespace App\Services;

use App\Models\Order;

class OrderStatusTransition
{
    /**
     * @return list<string>
     */
    public static function allowedTargetsForOrder(Order $order): array
    {
        $status = (string) $order->status;
        $delivery = $order->fulfillment_type === 'delivery';

        return match ($status) {
            'pending' => ['preparing', 'cancelled'],
            'paid' => ['preparing', 'cancelled'],
            'preparing' => ['ready', 'cancelled'],
            'ready' => $delivery
                ? ['out_for_delivery', 'completed', 'cancelled']
                : ['completed', 'cancelled'],
            'out_for_delivery' => ['completed', 'cancelled'],
            'completed' => [],
            'cancelled' => [],
            'pending_payment' => ['cancelled'],
            'authorized' => ['cancelled'],
            'payment_failed' => ['cancelled'],
            'payment_expired' => ['cancelled'],
            default => [],
        };
    }

    public static function canTransition(Order $order, string $to): bool
    {
        $from = (string) $order->status;
        if ($from === $to) {
            return true;
        }

        return in_array($to, self::allowedTargetsForOrder($order), true);
    }

    public static function assertCanTransition(Order $order, string $to): void
    {
        $from = (string) $order->status;
        if (! self::canTransition($order, $to)) {
            abort(422, 'Cannot change order status from "'.self::label($from).'" to "'.self::label($to).'".');
        }
    }

    private static function label(string $s): string
    {
        return $s === '' ? '(empty)' : $s;
    }

    /**
     * @return list<string>
     */
    public static function allTransitionTargets(): array
    {
        return ['preparing', 'ready', 'out_for_delivery', 'completed', 'cancelled'];
    }

    /**
     * Values accepted in API validation (includes current states for no-op updates).
     *
     * @return list<string>
     */
    public static function allKnownStatuses(): array
    {
        $statuses = [
            'pending',
            'paid',
            'preparing',
            'ready',
            'out_for_delivery',
            'completed',
            'cancelled',
            'pending_payment',
            'authorized',
            'payment_failed',
            'payment_expired',
        ];

        return array_values(array_unique($statuses));
    }

    /**
     * Status filter values for admin list (subset; omit rare internal-only if needed).
     *
     * @return list<string>
     */
    public static function filterableStatuses(): array
    {
        return [
            'pending',
            'pending_payment',
            'authorized',
            'paid',
            'preparing',
            'ready',
            'out_for_delivery',
            'completed',
            'cancelled',
            'payment_failed',
            'payment_expired',
        ];
    }
}
