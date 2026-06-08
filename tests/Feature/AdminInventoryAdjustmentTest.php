<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminInventoryAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_adjust_inventory_and_logs_movement(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $category = Category::factory()->create();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Inventory Item',
            'slug' => 'inventory-item',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => 'Regular',
            'price' => 99,
            'is_active' => true,
            'track_stock' => true,
            'stock_on_hand' => 10,
            'low_stock_threshold' => 3,
        ]);

        $this->postJson('/api/admin/inventory/adjust', [
            'variant_id' => $variant->id,
            'delta' => -2,
            'reason' => 'manual_adjustment',
            'note' => 'stock count correction',
        ])->assertOk()
            ->assertJsonPath('data.stock_on_hand', 8);

        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'delta' => -2,
            'stock_before' => 10,
            'stock_after' => 8,
        ]);
    }
}

