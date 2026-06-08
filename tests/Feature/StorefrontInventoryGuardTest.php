<?php

namespace Tests\Feature;

use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StorefrontInventoryGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_blocks_when_stock_is_insufficient(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = User::factory()->create(['email_verified_at' => now()]);
        Sanctum::actingAs($user);

        $variant = ProductVariant::query()->firstOrFail();
        $variant->track_stock = true;
        $variant->stock_on_hand = 1;
        $variant->save();

        $this->postJson('/api/orders', [
            'customer_name' => 'Stock User',
            'customer_phone' => '09171234567',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
            ],
        ])->assertStatus(422);
    }
}

