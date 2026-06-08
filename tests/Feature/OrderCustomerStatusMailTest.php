<?php

namespace Tests\Feature;

use App\Mail\OrderOutForDeliveryCustomerMail;
use App\Mail\OrderReadyCustomerMail;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrderCustomerStatusMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_sends_ready_email_when_status_set_to_ready_with_customer_email(): void
    {
        Mail::fake();

        $order = Order::factory()->create([
            'status' => 'preparing',
            'customer_email' => 'cust@example.com',
        ]);

        $order->status = 'ready';
        $order->save();

        Mail::assertSent(OrderReadyCustomerMail::class, function (OrderReadyCustomerMail $mail) use ($order) {
            return $mail->order->is($order);
        });

        $this->assertNotNull($order->fresh()->notified_ready_at);
    }

    public function test_sends_out_for_delivery_email_for_delivery_orders(): void
    {
        Mail::fake();

        $order = Order::factory()->create([
            'status' => 'ready',
            'fulfillment_type' => 'delivery',
            'delivery_address' => '123 St',
            'customer_email' => 'cust@example.com',
        ]);

        $order->status = 'out_for_delivery';
        $order->save();

        Mail::assertSent(OrderOutForDeliveryCustomerMail::class, function (OrderOutForDeliveryCustomerMail $mail) use ($order) {
            return $mail->order->is($order);
        });

        $this->assertNotNull($order->fresh()->notified_out_for_delivery_at);
    }

    public function test_does_not_send_ready_email_without_customer_email(): void
    {
        Mail::fake();

        $order = Order::factory()->create([
            'status' => 'preparing',
            'customer_email' => null,
        ]);

        $order->status = 'ready';
        $order->save();

        Mail::assertNothingSent();
    }
}
