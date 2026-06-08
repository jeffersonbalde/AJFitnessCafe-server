<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\InventoryReservationService;
use App\Services\MayaCheckoutService;
use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Guest checkout — totals are always computed server-side from DB prices.
 */
class OrderController extends Controller
{
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $paymentMethod = $data['payment_method'] ?? null;
        $wantsMayaCheckout = $paymentMethod === 'maya_checkout';
        $clientBaseUrl = $this->detectClientBaseUrl($request);

        $authUser = auth('sanctum')->user();

        if ($authUser !== null && ! $authUser->is_admin && $authUser->isStorefrontSuspended()) {
            abort(403, 'Your account has been suspended.');
        }

        $result = DB::transaction(function () use ($data, $wantsMayaCheckout, $authUser) {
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

            $email = isset($data['customer_email']) ? trim((string) $data['customer_email']) : '';
            if ($email === '' && $authUser !== null) {
                $email = (string) $authUser->email;
            }

            $order = Order::query()->create([
                'user_id' => $authUser?->id,
                'order_number' => $this->makeOrderNumber(),
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $email !== '' ? $email : null,
                'fulfillment_type' => $data['fulfillment_type'],
                'delivery_address' => $data['fulfillment_type'] === 'delivery'
                    ? trim((string) ($data['delivery_address'] ?? ''))
                    : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'grand_total' => $grand,
                'payment_method' => $wantsMayaCheckout ? 'maya_checkout' : null,
                'status' => $wantsMayaCheckout ? 'pending_payment' : 'pending',
            ]);

            foreach ($lines as $line) {
                $order->items()->create($line);
            }

            /** @var InventoryReservationService $reservationService */
            $reservationService = app(InventoryReservationService::class);
            foreach ($reservationItems as $ri) {
                $reservationService->reserve($order, $ri['variant'], $ri['qty'], $authUser?->id);
            }

            return [
                'order' => $order->load('items'),
                'lines' => $lines,
            ];
        });

        $order = $result['order'];
        $lines = $result['lines'];

        if (! $wantsMayaCheckout) {
            return response()->json([
                'order' => new OrderResource($order),
            ], 201);
        }

        $successUrl = rtrim($clientBaseUrl, '/') . '/order/thanks?ref=' . $order->order_number;
        $failureUrl = rtrim($clientBaseUrl, '/') . '/order/thanks?ref=' . $order->order_number;
        $cancelUrl = rtrim($clientBaseUrl, '/') . '/order/thanks?ref=' . $order->order_number;

        /** @var MayaCheckoutService $maya */
        $maya = app(MayaCheckoutService::class)->createCheckout(
            $order,
            $lines,
            $successUrl,
            $failureUrl,
            $cancelUrl,
        );

        $order->maya_checkout_id = $maya['checkoutId'] ?? null;
        $order->save();

        return response()->json([
            'order' => new OrderResource($order),
            'maya_checkout' => $maya,
        ], 201);
    }

    public function show(string $orderNumber): OrderResource
    {
        $order = Order::query()
            ->with('items')
            ->where('order_number', $orderNumber)
            ->firstOrFail();

        /** @var MayaCheckoutService $maya */
        $maya = app(MayaCheckoutService::class);
        $maya->reconcilePendingOrder($order);
        $order->refresh();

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

    private function detectClientBaseUrl(StoreOrderRequest $request): string
    {
        $origin = (string) $request->headers->get('origin', '');
        if ($origin !== '') return $origin;

        $referer = (string) $request->headers->get('referer', '');
        if ($referer !== '') {
            // Strip path/query from referer.
            return (string) parse_url($referer, PHP_URL_SCHEME) . '://' . (string) parse_url($referer, PHP_URL_HOST);
        }

        return (string) config('app.url');
    }
}
