<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Ensure the seeded admin credentials can access the admin API/UI even
        // if the user row already existed before `is_admin` was added.
        if (! DB::getSchemaBuilder()->hasColumn('users', 'is_admin')) {
            return;
        }

        DB::table('users')
            ->where('email', 'admin@admin.com')
            ->update(['is_admin' => 1]);
    }

    public function down(): void
    {
        // Keep it simple: do not attempt to revert production seed flags.
    }
};

