<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentEvent;
use App\Services\InventoryReservationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class MayaCheckoutService
{
    /**
     * When the customer returns from Maya, the thank-you page polls GET /orders/{ref}.
     * Webhooks cannot reach localhost, so we reconcile with Maya's retrieval API (their documented fallback).
     */
    public function reconcilePendingOrder(Order $order): void
    {
        if ($order->payment_method !== 'maya_checkout') {
            return;
        }

        if (! in_array($order->status, ['pending_payment', 'authorized'], true)) {
            return;
        }

        $publicKey = (string) env('MAYA_PUBLIC_KEY', '');
        $secretKey = (string) env('MAYA_SECRET_KEY', '');
        if ($publicKey === '' && $secretKey === '') {
            return;
        }

        $cacheKey = 'maya_reconcile:'.$order->id;
        if (Cache::has($cacheKey)) {
            return;
        }

        // Throttle Maya retrieval calls (thank-you page polls every ~2s).
        Cache::put($cacheKey, true, 3);

        try {
            $resolved = null;

            if ($order->maya_checkout_id) {
                $resolved = $this->fetchPaymentStatusByCheckoutId((string) $order->maya_checkout_id);
            }

            if ($resolved === null && $secretKey !== '') {
                $resolved = $this->fetchPaymentViaRequestReferenceNumber(
                    (string) $order->order_number,
                    $order->maya_checkout_id ? (string) $order->maya_checkout_id : null,
                );
            }

            if ($resolved === null || ($resolved['status'] ?? '') === '') {
                return;
            }

            $this->mergeMayaPaymentIntoOrder(
                $order,
                (string) $resolved['status'],
                isset($resolved['id']) ? (string) $resolved['id'] : null,
                'reconcile',
                $resolved,
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function mergeMayaPaymentIntoOrder(
        Order $order,
        string $mayaStatus,
        ?string $paymentId,
        string $source = 'system',
        ?array $payload = null,
    ): void
    {
        $beforeStatus = (string) $order->status;
        $order->payment_method = 'maya_checkout';
        $order->maya_payment_status = $mayaStatus;

        if ($paymentId !== null && $paymentId !== '') {
            $order->maya_payment_id = $paymentId;
        }

        $mapped = $this->mapMayaStatusToOrderStatus($mayaStatus);
        if ($mapped !== null) {
            $order->status = $mapped;
        }

        $order->save();
        $this->applyReservationTransition($order, $beforeStatus, (string) $order->status);
        PaymentEvent::query()->create([
            'order_id' => $order->id,
            'source' => $source,
            'provider' => 'maya',
            'provider_status' => $mayaStatus,
            'provider_payment_id' => $paymentId,
            'payload' => $payload,
        ]);
    }

    private function applyReservationTransition(Order $order, string $from, string $to): void
    {
        /** @var InventoryReservationService $reservations */
        $reservations = app(InventoryReservationService::class);

        if ($to === 'paid' && $from !== 'paid') {
            $reservations->convertForOrder($order);
            return;
        }
        if (in_array($to, ['cancelled', 'payment_failed', 'payment_expired'], true)) {
            $reservations->releaseForOrder($order, 'reservation_released');
        }
    }

    /**
     * Map Maya payment state to our order.status. Null = still in-flight; keep pending_payment.
     */
    public function mapMayaStatusToOrderStatus(string $mayaStatus): ?string
    {
        return match ($mayaStatus) {
            'PAYMENT_SUCCESS', 'CAPTURED', 'DONE' => 'paid',
            'AUTHORIZED' => 'authorized',
            'PAYMENT_FAILED', 'AUTH_FAILED' => 'payment_failed',
            'PAYMENT_CANCELLED' => 'cancelled',
            'PAYMENT_EXPIRED' => 'payment_expired',
            default => null,
        };
    }

    private function gatewayBaseUrl(): string
    {
        $env = strtolower((string) env('MAYA_ENV', 'sandbox'));

        return $env === 'production'
            ? 'https://pg.paymaya.com'
            : 'https://pg-sandbox.paymaya.com';
    }

    /**
     * @return array{id: string|null, status: string}|null
     */
    private function fetchPaymentStatusByCheckoutId(string $checkoutId): ?array
    {
        $base = $this->gatewayBaseUrl();
        $url = $base.'/payments/v1/payments/'.rawurlencode($checkoutId).'/status';

        foreach ($this->keysForStatusLookup() as $key) {
            if ($key === '') {
                continue;
            }
            $response = Http::withBasicAuth($key, '')
                ->acceptJson()
                ->timeout(12)
                ->get($url);

            if (! $response->successful()) {
                continue;
            }

            $data = $response->json();
            $status = $data['status'] ?? null;
            if (! is_string($status) || $status === '') {
                continue;
            }

            return [
                'id' => isset($data['id']) ? (string) $data['id'] : $checkoutId,
                'status' => $status,
            ];
        }

        return null;
    }

    /**
     * @return array{id: string|null, status: string}|null
     */
    private function fetchPaymentViaRequestReferenceNumber(string $rrn, ?string $preferPaymentId): ?array
    {
        $secretKey = (string) env('MAYA_SECRET_KEY', '');
        if ($secretKey === '') {
            return null;
        }

        $base = $this->gatewayBaseUrl();
        $url = $base.'/payments/v1/payment-rrns/'.rawurlencode($rrn);

        $response = Http::withBasicAuth($secretKey, '')
            ->acceptJson()
            ->timeout(12)
            ->get($url);

        if (! $response->successful()) {
            return null;
        }

        $rows = $response->json();
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        $payment = null;
        if ($preferPaymentId !== null && $preferPaymentId !== '') {
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }
                if (($row['id'] ?? null) === $preferPaymentId) {
                    $payment = $row;
                    break;
                }
            }
        }

        if ($payment === null) {
            if (count($rows) > 1) {
                usort($rows, function ($a, $b) {
                    $ta = is_array($a) ? (string) ($a['updatedAt'] ?? $a['createdAt'] ?? '') : '';
                    $tb = is_array($b) ? (string) ($b['updatedAt'] ?? $b['createdAt'] ?? '') : '';

                    return strcmp($tb, $ta);
                });
            }
            $payment = is_array($rows[0]) ? $rows[0] : null;
        }

        if ($payment === null || ! is_array($payment)) {
            return null;
        }

        $status = $payment['status'] ?? null;
        if (! is_string($status) || $status === '') {
            return null;
        }

        return [
            'id' => isset($payment['id']) ? (string) $payment['id'] : null,
            'status' => $status,
        ];
    }

    /**
     * @return list<string>
     */
    private function keysForStatusLookup(): array
    {
        return [
            (string) env('MAYA_PUBLIC_KEY', ''),
            (string) env('MAYA_SECRET_KEY', ''),
        ];
    }

    public function createCheckout(
        Order $order,
        array $lines,
        string $successUrl,
        string $failureUrl,
        string $cancelUrl,
    ): array {
        $publicKey = (string) env('MAYA_PUBLIC_KEY', '');
        if ($publicKey === '') {
            throw new \RuntimeException('MAYA_PUBLIC_KEY is not configured.');
        }

        $baseUrl = $this->gatewayBaseUrl();

        $checkoutEndpoint = $baseUrl . '/checkout/v1/checkouts';

        [$firstName, $lastName] = $this->splitName($order->customer_name);

        $buyerContact = [
            'phone' => $this->normalizePhone($order->customer_phone),
        ];
        if ($order->customer_email) {
            $buyerContact['email'] = $order->customer_email;
        }

        $payload = [
            'totalAmount' => [
                'currency' => 'PHP',
                'value' => (string) number_format((float) $order->grand_total, 2, '.', ''),
            ],
            'buyer' => array_merge(
                ['firstName' => $firstName, 'contact' => $buyerContact],
                $lastName !== '' ? ['lastName' => $lastName] : [],
            ),
            'items' => array_values(array_map(function ($line) {
                return [
                    'name' => (string) $line['product_name'],
                    'code' => (string) $line['product_variant_id'],
                    'description' => (string) ($line['variant_label'] ?? ''),
                    'quantity' => (string) $line['quantity'],
                    'amount' => [
                        'value' => (float) $line['unit_price'],
                    ],
                    'totalAmount' => [
                        'value' => (float) $line['line_total'],
                    ],
                ];
            }, $lines)),
            'redirectUrl' => [
                'success' => $successUrl,
                'failure' => $failureUrl,
                'cancel' => $cancelUrl,
            ],
            'requestReferenceNumber' => $order->order_number,
        ];

        // Basic Authentication: username = PUBLIC API KEY, password intentionally left blank.
        $response = Http::withBasicAuth($publicKey, '')
            ->acceptJson()
            ->post($checkoutEndpoint, $payload);

        if (! $response->successful()) {
            $body = $response->body();
            throw new \RuntimeException('Maya checkout creation failed: ' . $body);
        }

        $data = $response->json();

        return [
            'checkoutId' => $data['checkoutId'] ?? null,
            'redirectUrl' => $data['redirectUrl'] ?? null,
        ];
    }

    private function splitName(string $fullName): array
    {
        $name = trim($fullName);
        if ($name === '') return ['Customer', ''];

        $parts = preg_split('/\s+/', $name) ?: [];
        $first = $parts[0] ?? 'Customer';
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : '';

        return [$first, $last];
    }

    private function normalizePhone(string $phone): string
    {
        $p = preg_replace('/\s+/', '', $phone);
        if ($p === '') return '+639000000000';

        if (str_starts_with($p, '0')) {
            return '+63' . substr($p, 1);
        }

        if (str_starts_with($p, '+')) {
            return $p;
        }

        // Fallback: assume local 0XXXXXXXXX format missing leading 0.
        if (ctype_digit($p)) return '+63' . $p;

        return $p;
    }
}

