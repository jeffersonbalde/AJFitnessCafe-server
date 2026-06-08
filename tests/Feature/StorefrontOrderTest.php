<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorefrontOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_place_order(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = \App\Models\ProductVariant::query()->firstOrFail();

        $this->postJson('/api/orders', [
            'customer_name' => 'Guest User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])->assertUnauthorized();
    }

    public function test_authenticated_customer_can_place_pickup_order_with_server_totals(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = \App\Models\ProductVariant::query()->firstOrFail();
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Test User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonStructure(['order' => ['order_number', 'grand_total', 'items']]);

        $num = $response->json('order.order_number');
        $this->assertNotEmpty($num);
        $this->assertDatabaseHas('orders', ['order_number' => $num]);
        $this->assertEquals(1, Order::query()->first()->items()->count());
    }

    public function test_delivery_requires_address_and_adds_fee(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = \App\Models\ProductVariant::query()->firstOrFail();
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        $this->postJson('/api/orders', [
            'customer_name' => 'Test User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'delivery',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])->assertStatus(422);

        $fee = (float) config('storefront.delivery_fee_flat', 50);
        $unit = (float) $variant->price;

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Test User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'delivery',
            'delivery_address' => '123 Main St, Pagadian City',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ]);

        $response->assertCreated();
        $this->assertEqualsWithDelta($unit + $fee, (float) $response->json('order.grand_total'), 0.01);
    }

    public function test_can_fetch_order_by_order_number(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = \App\Models\ProductVariant::query()->firstOrFail();
        $customer = User::factory()->create();
        Sanctum::actingAs($customer);

        $create = $this->postJson('/api/orders', [
            'customer_name' => 'Test User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ]);

        $num = $create->json('order.order_number');
        $this->getJson("/api/orders/{$num}")
            ->assertOk()
            ->assertJsonPath('data.order_number', $num);
    }

    public function test_admin_can_list_orders(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/orders')->assertOk();
    }
}
