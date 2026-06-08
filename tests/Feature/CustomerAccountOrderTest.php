<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerAccountOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_orders_requires_authentication(): void
    {
        $this->getJson('/api/me/orders')->assertUnauthorized();
    }

    public function test_me_orders_returns_only_orders_for_authenticated_customer(): void
    {
        $a = User::factory()->create(['email' => 'a@example.com']);
        $b = User::factory()->create(['email' => 'b@example.com']);

        Order::factory()->create([
            'user_id' => $a->id,
            'order_number' => 'AJ-TESTUSERA',
        ]);
        Order::factory()->create([
            'user_id' => $b->id,
            'order_number' => 'AJ-TESTUSERB',
        ]);

        Sanctum::actingAs($a);

        $this->getJson('/api/me/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.order_number', 'AJ-TESTUSERA');
    }

    public function test_authenticated_storefront_order_sets_user_id(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = \App\Models\ProductVariant::query()->firstOrFail();
        $customer = User::factory()->create([
            'email' => 'shopper@example.com',
            'is_admin' => false,
        ]);

        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/orders', [
            'customer_name' => 'Shopper Name',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ]);

        $response->assertCreated();
        $num = $response->json('order.order_number');
        $this->assertNotEmpty($num);
        $this->assertDatabaseHas('orders', [
            'order_number' => $num,
            'user_id' => $customer->id,
        ]);
    }

    public function test_unverified_customer_cannot_place_storefront_order(): void
    {
        $this->seed(CatalogSeeder::class);
        $variant = \App\Models\ProductVariant::query()->firstOrFail();
        $customer = User::factory()->unverified()->create();
        Sanctum::actingAs($customer);

        $this->postJson('/api/orders', [
            'customer_name' => 'Shopper Name',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 1],
            ],
        ])->assertForbidden();
    }
}
