<?php

namespace App\Http\Controllers\Api\Maya;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\MayaCheckoutService;
use Illuminate\Http\Request;

class MayaCheckoutWebhookController extends Controller
{
    public function handle(Request $request)
    {
        if (! $this->hasValidSignature($request)) {
            return response()->json(['ok' => false, 'message' => 'Invalid signature.'], 401);
        }

        $payload = $request->json()->all();

        $orderNumber = $payload['requestReferenceNumber'] ?? null;
        $paymentStatus = $payload['paymentStatus'] ?? null;
        $paymentId = $payload['id'] ?? null;

        if (! $orderNumber || ! $paymentStatus) {
            return response()->json(['ok' => false], 400);
        }

        $order = Order::query()->where('order_number', $orderNumber)->first();
        if (! $order) {
            return response()->json(['ok' => false], 404);
        }

        // Idempotency: if this exact payment event was already applied, just ACK.
        if ($paymentId && $order->maya_payment_id && $order->maya_payment_id === $paymentId) {
            return response()->json(['ok' => true]);
        }

        app(MayaCheckoutService::class)->mergeMayaPaymentIntoOrder(
            $order,
            (string) $paymentStatus,
            $paymentId,
            'webhook',
            is_array($payload) ? $payload : null,
        );

        return response()->json(['ok' => true]);
    }

    private function hasValidSignature(Request $request): bool
    {
        $secret = (string) env('MAYA_WEBHOOK_SECRET', '');
        if ($secret === '') {
            // Local/dev fallback. In production, set MAYA_WEBHOOK_SECRET.
            return true;
        }

        $provided = (string) ($request->header('x-maya-signature')
            ?? $request->header('x-signature')
            ?? '');
        if ($provided === '') {
            return false;
        }

        $computed = hash_hmac('sha256', (string) $request->getContent(), $secret);

        return hash_equals($computed, trim($provided));
    }
}

