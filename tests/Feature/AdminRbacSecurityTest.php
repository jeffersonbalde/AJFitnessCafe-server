<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminRbacSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_cannot_access_settings_update_without_permission(): void
    {
        $staff = User::factory()->create([
            'is_admin' => true,
            'role' => 'staff',
        ]);
        Sanctum::actingAs($staff);

        $this->patchJson('/api/admin/settings', [
            'store_phone' => '09170000000',
        ])->assertForbidden();
    }

    public function test_viewer_can_view_orders_but_cannot_update_order(): void
    {
        $viewer = User::factory()->create([
            'is_admin' => true,
            'role' => 'viewer',
        ]);
        Sanctum::actingAs($viewer);
        $order = Order::factory()->create();

        $this->getJson('/api/admin/orders')->assertOk();
        $this->patchJson("/api/admin/orders/{$order->id}", [
            'status' => 'cancelled',
        ])->assertForbidden();
    }

    public function test_owner_can_revoke_other_sessions(): void
    {
        $owner = User::factory()->create([
            'is_admin' => true,
            'role' => 'owner',
        ]);

        $owner->createToken('other');
        $owner->createToken('another');
        Sanctum::actingAs($owner, ['*'], 'sanctum');

        $this->postJson('/api/admin/security/sessions/revoke-others')
            ->assertOk()
            ->assertJsonPath('deleted_count', 2);
    }
}

