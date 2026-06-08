<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOrderListFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_orders_by_status(): void
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        Order::factory()->create(['status' => 'paid']);
        Order::factory()->create(['status' => 'completed']);

        $response = $this->getJson('/api/admin/orders?status=paid');
        $response->assertOk();
        $this->assertSame(1, count((array) $response->json('data')));
        $this->assertSame('paid', $response->json('data.0.status'));
    }

    public function test_admin_can_filter_by_date_range(): void
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        Order::factory()->create([
            'created_at' => now()->subDays(5),
            'status' => 'paid',
        ]);
        Order::factory()->create([
            'created_at' => now()->subDays(1),
            'status' => 'paid',
        ]);

        $from = now()->subDays(2)->format('Y-m-d');
        $to = now()->format('Y-m-d');

        $response = $this->getJson("/api/admin/orders?date_from={$from}&date_to={$to}");
        $response->assertOk();
        $this->assertSame(1, count((array) $response->json('data')));
    }

    public function test_admin_orders_include_pagination_meta(): void
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        Order::factory()->count(3)->create();

        $response = $this->getJson('/api/admin/orders?per_page=2');
        $response->assertOk()
            ->assertJsonStructure(['meta', 'links', 'data'])
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.total', 3);
    }

    public function test_admin_can_filter_orders_by_search_and_fulfillment(): void
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        Order::factory()->create([
            'order_number' => 'AJ-ABC12345',
            'customer_name' => 'Jane Filter',
            'customer_phone' => '09171234567',
            'customer_email' => 'jane@example.com',
            'fulfillment_type' => 'delivery',
        ]);
        Order::factory()->create([
            'order_number' => 'AJ-ZZZ99999',
            'customer_name' => 'Other Person',
            'customer_phone' => '09999999999',
            'customer_email' => 'other@example.com',
            'fulfillment_type' => 'pickup',
        ]);

        $response = $this->getJson('/api/admin/orders?q=jane&fulfillment_type=delivery');
        $response->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.order_number', 'AJ-ABC12345');
    }

    public function test_admin_can_export_orders_csv(): void
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        Order::factory()->create([
            'order_number' => 'AJ-EXPORT001',
            'status' => 'paid',
        ]);

        $response = $this->get('/api/admin/orders/export?status=paid');
        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Order #', $csv);
        $this->assertStringContainsString('AJ-EXPORT001', $csv);
    }
}
