<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminOpsBoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_ops_board_and_assign_dispatch(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $order = Order::factory()->create([
            'status' => 'ready',
        ]);

        $this->getJson('/api/admin/ops/board?tab=dispatch')
            ->assertOk()
            ->assertJsonPath('data.0.id', $order->id);

        $this->patchJson("/api/admin/ops/orders/{$order->id}/dispatch", [
            'dispatch_assignee' => 'Rider A',
            'dispatch_eta_minutes' => 30,
        ])->assertOk()
            ->assertJsonPath('data.dispatch_assignee', 'Rider A')
            ->assertJsonPath('data.dispatch_eta_minutes', 30);
    }
}

