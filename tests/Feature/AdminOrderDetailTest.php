<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentEvent;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOrderDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_view_admin_order_detail(): void
    {
        $order = Order::factory()->create();

        $this->getJson("/api/admin/orders/{$order->id}")->assertUnauthorized();
    }

    public function test_admin_can_view_order_detail_with_maya_fields(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = ProductVariant::query()->firstOrFail();
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $order = Order::query()->create([
            'order_number' => 'AJ-TEST1234',
            'customer_name' => 'Lee',
            'customer_phone' => '09170000000',
            'customer_email' => 'lee@example.com',
            'fulfillment_type' => 'pickup',
            'delivery_address' => null,
            'notes' => 'Extra hot',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'grand_total' => 100,
            'status' => 'paid',
            'payment_method' => 'maya_checkout',
            'maya_checkout_id' => 'checkout-uuid-1',
            'maya_payment_id' => 'pay-uuid-1',
            'maya_payment_status' => 'PAYMENT_SUCCESS',
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Juice',
            'variant_label' => 'L',
            'unit_price' => 100,
            'quantity' => 1,
            'line_total' => 100,
        ]);
        PaymentEvent::query()->create([
            'order_id' => $order->id,
            'source' => 'webhook',
            'provider' => 'maya',
            'provider_status' => 'PAYMENT_SUCCESS',
            'provider_payment_id' => 'pay-uuid-1',
            'payload' => ['id' => 'pay-uuid-1'],
        ]);

        $response = $this->getJson("/api/admin/orders/{$order->id}");
        $response->assertOk()
            ->assertJsonPath('data.maya_checkout_id', 'checkout-uuid-1')
            ->assertJsonPath('data.maya_payment_id', 'pay-uuid-1')
            ->assertJsonPath('data.allowed_next_statuses', ['preparing', 'cancelled'])
            ->assertJsonPath('data.payment_events.0.provider_status', 'PAYMENT_SUCCESS')
            ->assertJsonPath('data.items.0.product_name', 'Juice');
    }

    public function test_admin_can_advance_paid_to_preparing(): void
    {
        $order = Order::factory()->create(['status' => 'paid']);
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $this->patchJson("/api/admin/orders/{$order->id}", [
            'status' => 'preparing',
            'admin_note' => 'Kitchen started',
        ])->assertOk()
            ->assertJsonPath('data.status', 'preparing')
            ->assertJsonPath('data.admin_note', 'Kitchen started');

        $this->assertSame('preparing', $order->fresh()->status);
    }

    public function test_admin_cannot_skip_workflow(): void
    {
        $order = Order::factory()->create(['status' => 'paid']);
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $this->patchJson("/api/admin/orders/{$order->id}", [
            'status' => 'completed',
        ])->assertStatus(422);
    }

    public function test_admin_can_update_admin_note_only(): void
    {
        $order = Order::factory()->create(['status' => 'preparing']);
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $this->patchJson("/api/admin/orders/{$order->id}", [
            'admin_note' => 'Call when ready',
        ])->assertOk()
            ->assertJsonPath('data.admin_note', 'Call when ready');

        $this->assertSame('preparing', $order->fresh()->status);
    }

    public function test_non_admin_forbidden(): void
    {
        $order = Order::factory()->create();
        $user = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($user);

        $this->getJson("/api/admin/orders/{$order->id}")->assertForbidden();
    }

    public function test_delivery_order_ready_includes_out_for_delivery_option(): void
    {
        $order = Order::factory()->create([
            'status' => 'ready',
            'fulfillment_type' => 'delivery',
            'delivery_address' => 'Somewhere',
        ]);
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.allowed_next_statuses', ['out_for_delivery', 'completed', 'cancelled']);
    }

    public function test_pickup_order_ready_excludes_out_for_delivery(): void
    {
        $order = Order::factory()->create([
            'status' => 'ready',
            'fulfillment_type' => 'pickup',
        ]);
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $this->getJson("/api/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.allowed_next_statuses', ['completed', 'cancelled']);
    }
}
