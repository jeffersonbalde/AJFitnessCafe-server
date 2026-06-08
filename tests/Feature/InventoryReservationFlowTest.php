<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InventoryReservationFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_maya_checkout_creates_reservation_and_expire_releases_stock(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['email_verified_at' => now()]);
        Sanctum::actingAs($user);

        $variant = ProductVariant::query()->firstOrFail();
        $variant->track_stock = true;
        $variant->stock_on_hand = 5;
        $variant->save();

        $create = $this->postJson('/api/orders', [
            'customer_name' => 'Reserve User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'payment_method' => 'maya_checkout',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])->assertCreated();

        $orderId = $create->json('order.id');
        $this->assertNotNull($orderId);
        $this->assertDatabaseHas('inventory_reservations', [
            'order_id' => $orderId,
            'product_variant_id' => $variant->id,
            'status' => 'reserved',
        ]);
        $this->assertSame(3, (int) $variant->fresh()->stock_on_hand);

        \DB::table('inventory_reservations')
            ->where('order_id', $orderId)
            ->update(['expires_at' => now()->subMinute()]);

        $admin = User::factory()->create(['is_admin' => true, 'role' => 'owner']);
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/inventory/expire-reservations')
            ->assertOk();

        $this->assertSame(5, (int) $variant->fresh()->stock_on_hand);
    }
}

