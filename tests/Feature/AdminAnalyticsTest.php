<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_analytics_overview(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $order = Order::factory()->create([
            'status' => 'completed',
            'grand_total' => 300,
            'subtotal' => 250,
            'delivery_fee' => 50,
            'created_at' => now()->subDay(),
        ]);
        $category = Category::factory()->create();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Green Boost',
            'slug' => 'green-boost',
            'description' => null,
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => 'Regular',
            'sku' => 'GB-R',
            'price' => 150,
            'sort_order' => 0,
            'is_active' => true,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Green Boost',
            'variant_label' => 'Regular',
            'unit_price' => 150,
            'quantity' => 2,
            'line_total' => 300,
        ]);

        $this->getJson('/api/admin/analytics/overview')
            ->assertOk()
            ->assertJsonPath('data.kpis.order_count', 1)
            ->assertJsonPath('data.kpis.completed_orders', 1)
            ->assertJsonPath('data.top_products.0.product_name', 'Green Boost');
    }
}

