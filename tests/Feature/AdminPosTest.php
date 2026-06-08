<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPosTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_create_pos_order_and_mark_paid(): void
    {
        $staff = User::factory()->create([
            'is_admin' => true,
            'role' => 'staff',
        ]);
        Sanctum::actingAs($staff);

        $category = Category::factory()->create();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'POS Item',
            'slug' => 'pos-item',
            'description' => '',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => 'Regular',
            'sku' => 'POS-1',
            'price' => 25,
            'sort_order' => 0,
            'is_active' => true,
            'track_stock' => true,
            'stock_on_hand' => 10,
            'low_stock_threshold' => 1,
        ]);

        $create = $this->postJson('/api/admin/pos/orders', [
            'pos_terminal_label' => 'Counter1',
            'customer_name' => 'Walk-in',
            'customer_phone' => '09171234567',
            'customer_email' => 'walkin@example.com',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => $variant->id, 'quantity' => 2],
            ],
        ]);

        $create->assertCreated()
            ->assertJsonPath('order.channel', 'pos')
            ->assertJsonPath('order.status', 'pending');

        $orderId = (int) $create->json('order.id');

        $paid = $this->postJson('/api/admin/pos/orders/'.$orderId.'/mark-paid', [
            'payment_method' => 'manual_qr',
            'payment_reference' => 'REF123',
        ]);

        $paid->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment_method', 'manual_qr')
            ->assertJsonPath('data.payment_reference', 'REF123');
    }

    public function test_viewer_cannot_use_pos(): void
    {
        $viewer = User::factory()->create([
            'is_admin' => true,
            'role' => 'viewer',
        ]);
        Sanctum::actingAs($viewer);

        $this->postJson('/api/admin/pos/orders', [
            'customer_name' => 'Nope',
            'fulfillment_type' => 'pickup',
            'items' => [
                ['variant_id' => 1, 'quantity' => 1],
            ],
        ])->assertStatus(403);
    }
}

