<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class InventoryReservationService
{
    public function reserve(Order $order, ProductVariant $variant, int $qty, ?int $userId = null): void
    {
        DB::transaction(function () use ($order, $variant, $qty, $userId): void {
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->id);
            if ($locked->stock_on_hand < $qty) {
                abort(422, 'Insufficient stock for '.$locked->label.'.');
            }

            $before = (int) $locked->stock_on_hand;
            $after = $before - $qty;
            $locked->stock_on_hand = $after;
            $locked->save();

            InventoryReservation::query()->create([
                'order_id' => $order->id,
                'product_variant_id' => $locked->id,
                'quantity' => $qty,
                'status' => 'reserved',
                'expires_at' => now()->addMinutes((int) env('ORDER_RESERVATION_EXPIRES_MINUTES', 30)),
            ]);

            InventoryMovement::query()->create([
                'product_variant_id' => $locked->id,
                'order_id' => $order->id,
                'user_id' => $userId,
                'delta' => -1 * $qty,
                'reason' => 'reservation_created',
                'note' => 'Stock reserved for pending payment order.',
                'stock_before' => $before,
                'stock_after' => $after,
            ]);
        });
    }

    public function convertForOrder(Order $order): void
    {
        InventoryReservation::query()
            ->where('order_id', $order->id)
            ->where('status', 'reserved')
            ->update([
                'status' => 'converted',
                'resolved_at' => now(),
            ]);
    }

    public function releaseForOrder(Order $order, string $reason = 'reservation_released'): void
    {
        $rows = InventoryReservation::query()
            ->where('order_id', $order->id)
            ->where('status', 'reserved')
            ->get();

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, $order, $reason): void {
                $variant = ProductVariant::query()->lockForUpdate()->find($row->product_variant_id);
                if (! $variant) {
                    $row->status = 'released';
                    $row->resolved_at = now();
                    $row->save();
                    return;
                }
                $before = (int) $variant->stock_on_hand;
                $after = $before + (int) $row->quantity;
                $variant->stock_on_hand = $after;
                $variant->save();

                $row->status = $reason === 'reservation_expired' ? 'expired' : 'released';
                $row->resolved_at = now();
                $row->save();

                InventoryMovement::query()->create([
                    'product_variant_id' => $variant->id,
                    'order_id' => $order->id,
                    'user_id' => null,
                    'delta' => (int) $row->quantity,
                    'reason' => $reason,
                    'note' => 'Reserved stock returned.',
                    'stock_before' => $before,
                    'stock_after' => $after,
                ]);
            });
        }
    }

    public function expireOverdueReservations(): int
    {
        $orders = Order::query()
            ->whereIn('status', ['pending_payment', 'authorized'])
            ->whereHas('items')
            ->whereIn('id', function ($q) {
                $q->select('order_id')
                    ->from('inventory_reservations')
                    ->where('status', 'reserved')
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', now());
            })
            ->get();

        $count = 0;
        foreach ($orders as $order) {
            $this->releaseForOrder($order, 'reservation_expired');
            $order->status = 'payment_expired';
            $order->save();
            $count++;
        }

        return $count;
    }
}

