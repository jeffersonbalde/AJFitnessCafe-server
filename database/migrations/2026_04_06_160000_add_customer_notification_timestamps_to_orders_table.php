<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('notified_ready_at')->nullable()->after('receipt_sent_at');
            $table->timestamp('notified_out_for_delivery_at')->nullable()->after('notified_ready_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['notified_ready_at', 'notified_out_for_delivery_at']);
        });
    }
};
