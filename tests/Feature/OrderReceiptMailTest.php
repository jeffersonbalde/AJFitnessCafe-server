<?php

namespace Tests\Feature;

use App\Mail\OrderPaidReceiptMail;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderReceiptMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_sends_receipt_with_pdf_when_order_marked_paid_and_email_present(): void
    {
        Mail::fake();
        $this->seed(CatalogSeeder::class);
        $variant = ProductVariant::query()->firstOrFail();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/orders', [
            'customer_name' => 'Test User',
            'customer_phone' => '09171234567',
            'customer_email' => 'buyer@example.com',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $order = Order::query()->firstOrFail();
        $this->assertNull($order->receipt_sent_at);

        $order->status = 'paid';
        $order->save();

        Mail::assertSent(OrderPaidReceiptMail::class, function (OrderPaidReceiptMail $mail) use ($order) {
            return $mail->order->is($order);
        });

        $order->refresh();
        $this->assertNotNull($order->receipt_sent_at);
    }

    public function test_does_not_send_receipt_when_no_customer_email(): void
    {
        Mail::fake();
        $this->seed(CatalogSeeder::class);
        $variant = ProductVariant::query()->firstOrFail();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/orders', [
            'customer_name' => 'Test User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])->assertCreated();

        $order = Order::query()->firstOrFail();
        $order->customer_email = null;
        $order->save();

        $order->status = 'paid';
        $order->save();

        Mail::assertNothingSent();
        $this->assertNull($order->fresh()->receipt_sent_at);
    }
}
