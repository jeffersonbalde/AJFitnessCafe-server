<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
            $table->text('admin_customer_note')->nullable();
            $table->json('customer_tags')->nullable();
            $table->string('customer_segment', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'suspended_at',
                'admin_customer_note',
                'customer_tags',
                'customer_segment',
            ]);
        });
    }
};
