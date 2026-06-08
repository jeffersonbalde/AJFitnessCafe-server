<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCustomersTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_customers_with_stats(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $c1 = User::factory()->create([
            'name' => 'Patron One',
            'email' => 'patron1@example.com',
            'is_admin' => false,
            'role' => 'customer',
        ]);
        Order::factory()->create([
            'user_id' => $c1->id,
            'status' => 'paid',
            'grand_total' => 100.5,
        ]);
        Order::factory()->create([
            'user_id' => $c1->id,
            'status' => 'cancelled',
            'grand_total' => 50,
        ]);

        User::factory()->admin()->create(['email' => 'otherowner@example.com']);

        $response = $this->getJson('/api/admin/customers?q=patron');
        $response->assertOk();
        $data = $response->json('data');
        $this->assertIsArray($data);
        $this->assertSame(1, count($data));
        $this->assertSame($c1->id, $data[0]['id']);
        $this->assertSame(2, $data[0]['orders_count']);
        $this->assertSame('100.50', $data[0]['orders_total_ex_cancelled']);
    }

    public function test_admin_can_show_customer_with_orders(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $customer = User::factory()->create([
            'is_admin' => false,
            'role' => 'customer',
        ]);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'paid',
            'order_number' => 'AJ-CUSTSHOW1',
        ]);

        $response = $this->getJson('/api/admin/customers/'.$customer->id);
        $response->assertOk();
        $response->assertJsonPath('customer.id', $customer->id);
        $this->assertIsArray($response->json('orders'));
        $this->assertSame('AJ-CUSTSHOW1', $response->json('orders.0.order_number'));
    }

    public function test_show_admin_user_returns_404(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $other = User::factory()->admin()->create();

        $this->getJson('/api/admin/customers/'.$other->id)->assertNotFound();
    }

    public function test_non_admin_permission_denied(): void
    {
        $user = User::factory()->create([
            'is_admin' => true,
            'role' => 'customer',
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/customers')->assertStatus(403);
    }

    public function test_orders_can_filter_by_user_id(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $a = User::factory()->create(['role' => 'customer', 'is_admin' => false]);
        $b = User::factory()->create(['role' => 'customer', 'is_admin' => false]);

        Order::factory()->create(['user_id' => $a->id, 'order_number' => 'AJ-FILTER-A']);
        Order::factory()->create(['user_id' => $b->id, 'order_number' => 'AJ-FILTER-B']);

        $response = $this->getJson('/api/admin/orders?user_id='.$a->id);
        $response->assertOk();
        $this->assertSame(1, count((array) $response->json('data')));
        $this->assertSame('AJ-FILTER-A', $response->json('data.0.order_number'));
    }

    public function test_owner_can_update_customer_profile_and_suspend(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $customer = User::factory()->create([
            'name' => 'Old',
            'email' => 'old@example.com',
            'role' => 'customer',
            'is_admin' => false,
        ]);

        $this->patchJson('/api/admin/customers/'.$customer->id, [
            'name' => 'New Name',
            'phone' => '09171234567',
            'customer_segment' => 'VIP',
            'customer_tags' => ['vip', 'regular'],
            'admin_customer_note' => 'Allergic to nuts',
            'suspended' => true,
        ])->assertOk()
            ->assertJsonPath('customer.name', 'New Name')
            ->assertJsonPath('customer.is_suspended', true);

        $customer->refresh();
        $this->assertSame('New Name', $customer->name);
        $this->assertNotNull($customer->suspended_at);
    }

    public function test_staff_cannot_update_customer(): void
    {
        $staff = User::factory()->create([
            'is_admin' => true,
            'role' => 'staff',
        ]);
        Sanctum::actingAs($staff);

        $customer = User::factory()->create(['role' => 'customer', 'is_admin' => false]);

        $this->patchJson('/api/admin/customers/'.$customer->id, [
            'name' => 'Hacked',
        ])->assertStatus(403);
    }

    public function test_assign_guest_order_to_customer(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $customer = User::factory()->create([
            'email' => 'link@example.com',
            'role' => 'customer',
            'is_admin' => false,
        ]);

        $order = Order::factory()->create([
            'user_id' => null,
            'customer_email' => 'link@example.com',
            'order_number' => 'AJ-LINKME',
        ]);

        $this->postJson('/api/admin/orders/'.$order->id.'/assign-customer', [
            'user_id' => $customer->id,
        ])->assertOk()
            ->assertJsonPath('data.user_id', $customer->id);

        $this->assertSame($customer->id, $order->refresh()->user_id);
    }

    public function test_assign_order_rejects_email_mismatch_without_confirm(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $customer = User::factory()->create([
            'email' => 'a@example.com',
            'role' => 'customer',
            'is_admin' => false,
        ]);

        $order = Order::factory()->create([
            'user_id' => null,
            'customer_email' => 'b@example.com',
        ]);

        $this->postJson('/api/admin/orders/'.$order->id.'/assign-customer', [
            'user_id' => $customer->id,
        ])->assertStatus(422)
            ->assertJsonPath('email_mismatch', true);
    }

    public function test_show_includes_purchase_summary(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $category = Category::factory()->create();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Protein Bowl',
            'slug' => 'protein-bowl',
            'description' => '',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'label' => 'Large',
            'sku' => 'PB-L',
            'price' => 10,
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['role' => 'customer', 'is_admin' => false]);
        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'paid',
        ]);
        $order->items()->create([
            'product_variant_id' => $variant->id,
            'product_name' => 'Protein Bowl',
            'variant_label' => 'Large',
            'unit_price' => 10,
            'quantity' => 2,
            'line_total' => 20,
        ]);

        $res = $this->getJson('/api/admin/customers/'.$customer->id);
        $res->assertOk();
        $sum = $res->json('purchase_summary');
        $this->assertIsArray($sum);
        $this->assertNotEmpty($sum);
        $this->assertSame('Protein Bowl', $sum[0]['product_name']);
    }

    public function test_export_customers_csv_stream(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        User::factory()->create([
            'email' => 'csv@example.com',
            'role' => 'customer',
            'is_admin' => false,
        ]);

        $response = $this->get('/api/admin/customers/export');
        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('csv@example.com', $csv);
    }

    public function test_suspended_storefront_customer_me_returns_403(): void
    {
        $customer = User::factory()->create([
            'role' => 'customer',
            'is_admin' => false,
            'email_verified_at' => now(),
            'suspended_at' => now(),
        ]);
        Sanctum::actingAs($customer);

        $this->getJson('/api/auth/me')
            ->assertStatus(403)
            ->assertJsonPath('account_suspended', true);
    }
}
