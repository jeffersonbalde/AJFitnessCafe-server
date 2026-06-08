<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MayaWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_rejects_invalid_signature_when_secret_is_configured(): void
    {
        putenv('MAYA_WEBHOOK_SECRET=test_secret');
        $_ENV['MAYA_WEBHOOK_SECRET'] = 'test_secret';
        $_SERVER['MAYA_WEBHOOK_SECRET'] = 'test_secret';

        $order = Order::factory()->create([
            'order_number' => 'AJ-SECURITY1',
            'status' => 'pending_payment',
            'payment_method' => 'maya_checkout',
        ]);

        $payload = [
            'requestReferenceNumber' => $order->order_number,
            'paymentStatus' => 'PAYMENT_SUCCESS',
            'id' => 'pm_123',
        ];

        $this->postJson('/api/maya/webhooks/checkout', $payload, [
            'X-Maya-Signature' => 'bad_signature',
        ])->assertStatus(401);
    }

    public function test_webhook_accepts_valid_signature_and_logs_payment_event(): void
    {
        putenv('MAYA_WEBHOOK_SECRET=test_secret');
        $_ENV['MAYA_WEBHOOK_SECRET'] = 'test_secret';
        $_SERVER['MAYA_WEBHOOK_SECRET'] = 'test_secret';

        $order = Order::factory()->create([
            'order_number' => 'AJ-SECURITY2',
            'status' => 'pending_payment',
            'payment_method' => 'maya_checkout',
        ]);

        $payload = [
            'requestReferenceNumber' => $order->order_number,
            'paymentStatus' => 'PAYMENT_SUCCESS',
            'id' => 'pm_abc',
        ];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $sig = hash_hmac('sha256', (string) $raw, 'test_secret');

        $this->call(
            'POST',
            '/api/maya/webhooks/checkout',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_MAYA_SIGNATURE' => $sig,
            ],
            $raw,
        )->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
            'maya_payment_status' => 'PAYMENT_SUCCESS',
            'maya_payment_id' => 'pm_abc',
        ]);
        $this->assertDatabaseHas('payment_events', [
            'order_id' => $order->id,
            'source' => 'webhook',
            'provider_status' => 'PAYMENT_SUCCESS',
            'provider_payment_id' => 'pm_abc',
        ]);
    }
}

