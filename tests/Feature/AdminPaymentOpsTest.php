<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminPaymentOpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_payment_alerts_and_record_refund(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $order = Order::factory()->create([
            'status' => 'payment_failed',
            'payment_method' => 'maya_checkout',
            'grand_total' => 120,
            'maya_payment_status' => 'PAYMENT_FAILED',
        ]);

        $this->getJson('/api/admin/payments/alerts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id);

        $this->postJson("/api/admin/orders/{$order->id}/refund", [
            'amount' => 20,
            'note' => 'Customer issue',
        ])->assertOk()
            ->assertJsonPath('data.refund_status', 'partial_refund');
    }
}

