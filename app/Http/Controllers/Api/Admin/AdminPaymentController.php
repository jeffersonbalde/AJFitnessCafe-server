<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminPaymentController extends Controller
{
    public function alerts(Request $request): JsonResponse
    {
        $rows = Order::query()
            ->where(function ($q): void {
                $q->whereIn('status', ['pending_payment', 'authorized', 'payment_failed', 'payment_expired'])
                    ->orWhere(function ($inner): void {
                        $inner->whereNotNull('refunded_amount')->where('refunded_amount', '>', 0);
                    });
            })
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get()
            ->map(fn (Order $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'status' => $o->status,
                'maya_payment_status' => $o->maya_payment_status,
                'refund_status' => $o->refund_status,
                'grand_total' => (string) $o->grand_total,
                'refunded_amount' => (string) ($o->refunded_amount ?? 0),
                'updated_at' => $o->updated_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $rows]);
    }

    public function refund(Request $request, Order $order, AuditLogger $audit): OrderResource
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $amount = round((float) $data['amount'], 2);
        $already = (float) ($order->refunded_amount ?? 0);
        $max = (float) $order->grand_total;
        if (($already + $amount) > $max + 0.0001) {
            abort(422, 'Refund exceeds order total.');
        }

        $order->refunded_amount = round($already + $amount, 2);
        $order->refund_status = abs((float) $order->refunded_amount - $max) < 0.01 ? 'refunded' : 'partial_refund';
        $order->refund_note = $data['note'] ?? $order->refund_note;
        $order->save();

        PaymentEvent::query()->create([
            'order_id' => $order->id,
            'source' => 'admin_refund',
            'provider' => 'maya',
            'provider_status' => $order->refund_status,
            'provider_payment_id' => $order->maya_payment_id,
            'payload' => [
                'amount' => $amount,
                'note' => $data['note'] ?? null,
            ],
        ]);

        $audit->log(
            action: 'admin.order.refund_recorded',
            targetType: 'order',
            targetId: $order->id,
            meta: ['amount' => $amount, 'refund_status' => $order->refund_status],
            request: $request,
        );

        $order->load(['items', 'paymentEvents']);
        return new OrderResource($order);
    }
}

