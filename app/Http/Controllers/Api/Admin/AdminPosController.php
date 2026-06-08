<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreatePosOrderRequest;
use App\Http\Requests\Admin\MarkPosOrderPaidRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\AuditLogger;
use App\Services\InventoryReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminPosController extends Controller
{
    public function createOrder(
        CreatePosOrderRequest $request,
        InventoryReservationService $reservations,
        AuditLogger $audit,
    ): JsonResponse {
        $data = $request->validated();

        $user = $request->user();

        $result = DB::transaction(function () use ($data, $reservations, $user) {
            $lines = [];
            $subtotal = 0.0;
            $reservationItems = [];

            foreach ($data['items'] as $row) {
                /** @var ProductVariant $variant */
                $variant = ProductVariant::query()
                    ->with('product')
                    ->whereKey($row['variant_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $variant->is_active || ! $variant->product->is_active) {
                    abort(422, 'One or more items are no longer available.');
                }

                $qty = (int) $row['quantity'];
                if ($variant->track_stock && $variant->stock_on_hand < $qty) {
                    abort(422, 'Insufficient stock for '.$variant->product->name.' '.$variant->label.'.');
                }

                $unit = (float) $variant->price;
                $lineTotal = round($unit * $qty, 2);
                $subtotal += $lineTotal;

                $lines[] = [
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'variant_label' => $variant->label,
                    'unit_price' => $unit,
                    'quantity' => $qty,
                    'line_total' => $lineTotal,
                ];

                if ($variant->track_stock) {
                    $reservationItems[] = ['variant' => $variant, 'qty' => $qty];
                }
            }

            $subtotal = round($subtotal, 2);
            $deliveryFee = $data['fulfillment_type'] === 'delivery'
                ? (float) config('storefront.delivery_fee_flat', 50)
                : 0.0;
            $grand = round($subtotal + $deliveryFee, 2);

            $order = Order::query()->create([
                'user_id' => null,
                'order_number' => $this->makeOrderNumber(),
                'channel' => 'pos',
                'pos_terminal_label' => isset($data['pos_terminal_label']) ? trim((string) $data['pos_terminal_label']) : null,
                'customer_name' => $data['customer_name'],
                'customer_phone' => isset($data['customer_phone']) ? trim((string) $data['customer_phone']) : '',
                'customer_email' => isset($data['customer_email']) ? strtolower(trim((string) $data['customer_email'])) : null,
                'fulfillment_type' => $data['fulfillment_type'],
                'delivery_address' => $data['fulfillment_type'] === 'delivery'
                    ? trim((string) ($data['delivery_address'] ?? ''))
                    : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'grand_total' => $grand,
                'payment_method' => null,
                'status' => 'pending',
            ]);

            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            foreach ($reservationItems as $ri) {
                $reservations->reserve($order, $ri['variant'], $ri['qty'], $user?->id);
            }

            return $order->load('items');
        });

        $audit->log(
            action: 'admin.pos.order.created',
            targetType: 'order',
            targetId: $result->id,
            meta: [
                'channel' => 'pos',
                'status' => $result->status,
                'grand_total' => (string) $result->grand_total,
            ],
            request: $request,
        );

        return response()->json([
            'order' => (new OrderResource($result))->toArray($request),
        ], 201);
    }

    public function showOrder(Order $order): OrderResource
    {
        $order->load(['items', 'paymentEvents']);

        return new OrderResource($order);
    }

    public function markPaid(
        MarkPosOrderPaidRequest $request,
        Order $order,
        InventoryReservationService $reservations,
        AuditLogger $audit,
    ): OrderResource|JsonResponse {
        if ($order->channel !== 'pos') {
            return response()->json(['message' => 'This is not a POS order.'], 422);
        }

        if ($order->status === 'paid') {
            $order->load(['items', 'paymentEvents']);
            return new OrderResource($order);
        }

        $data = $request->validated();

        $order->payment_method = (string) $data['payment_method'];
        $order->payment_reference = isset($data['payment_reference']) ? trim((string) $data['payment_reference']) : null;
        $order->paid_at = now();
        $order->status = 'paid';
        $order->save();

        $reservations->convertForOrder($order);

        $audit->log(
            action: 'admin.pos.order.mark_paid',
            targetType: 'order',
            targetId: $order->id,
            meta: [
                'payment_method' => $order->payment_method,
                'payment_reference' => $order->payment_reference,
            ],
            request: $request,
        );

        $order->refresh()->load(['items', 'paymentEvents']);

        return new OrderResource($order);
    }

    private function makeOrderNumber(): string
    {
        for ($i = 0; $i < 8; $i++) {
            $n = 'AJ-'.strtoupper(Str::random(8));
            if (! Order::query()->where('order_number', $n)->exists()) {
                return $n;
            }
        }

        return 'AJ-'.strtoupper(Str::uuid()->toString());
    }
}

