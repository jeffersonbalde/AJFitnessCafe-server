<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Default administrator (single admin for AJ Fitness Cafe backend).
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@admin.com'],
            [
                'name' => 'Administrator',
                'password' => '123456',
                'email_verified_at' => now(),
                'is_admin' => true,
                'role' => 'owner',
            ],
        );
    }
}
