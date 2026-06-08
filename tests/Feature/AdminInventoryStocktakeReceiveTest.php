<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminInventoryStocktakeReceiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_stocktake_sets_absolute_count_and_logs_movement(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $category = Category::factory()->create();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Stocktake Item',
            'slug' => 'stocktake-item',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => 'Regular',
            'price' => 50,
            'is_active' => true,
            'track_stock' => true,
            'stock_on_hand' => 10,
            'low_stock_threshold' => 2,
        ]);

        $this->postJson('/api/admin/inventory/stocktake', [
            'variant_id' => $variant->id,
            'counted' => 15,
            'note' => 'EOD count',
        ])->assertOk()
            ->assertJsonPath('data.stock_on_hand', 15);

        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'delta' => 5,
            'reason' => 'stocktake_adjustment',
            'stock_before' => 10,
            'stock_after' => 15,
        ]);
    }

    public function test_receive_increments_stock_and_logs_supplier(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $category = Category::factory()->create();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Receive Item',
            'slug' => 'receive-item',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => 'Regular',
            'price' => 50,
            'is_active' => true,
            'track_stock' => true,
            'stock_on_hand' => 5,
            'low_stock_threshold' => 2,
        ]);

        $this->postJson('/api/admin/inventory/receive', [
            'variant_id' => $variant->id,
            'quantity' => 7,
            'supplier_name' => 'Best Supplier',
            'reference' => 'INV-123',
            'note' => 'Delivery',
        ])->assertOk()
            ->assertJsonPath('data.stock_on_hand', 12);

        $this->assertDatabaseHas('inventory_movements', [
            'product_variant_id' => $variant->id,
            'delta' => 7,
            'reason' => 'supplier_receipt',
            'stock_before' => 5,
            'stock_after' => 12,
        ]);
    }
}

