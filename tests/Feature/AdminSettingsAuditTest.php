<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminSettingsAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_read_and_update_settings_and_creates_audit_log(): void
    {
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('data.delivery_fee_flat', 50);

        $payload = [
            'delivery_fee_flat' => 75,
            'store_phone' => '09171234567',
        ];

        $this->patchJson('/api/admin/settings', $payload)
            ->assertOk()
            ->assertJsonPath('data.delivery_fee_flat', 75)
            ->assertJsonPath('data.store_phone', '09171234567');

        $this->assertDatabaseHas('settings', ['key' => 'delivery_fee_flat', 'value' => '75']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.settings.updated']);
    }

    public function test_non_admin_cannot_access_settings_or_audit_logs(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/settings')->assertForbidden();
        $this->getJson('/api/admin/audit-logs')->assertForbidden();
    }
}

