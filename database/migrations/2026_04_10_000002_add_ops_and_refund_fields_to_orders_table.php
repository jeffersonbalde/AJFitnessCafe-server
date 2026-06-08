<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('dispatch_assignee', 120)->nullable()->after('admin_note');
            $table->unsignedInteger('dispatch_eta_minutes')->nullable()->after('dispatch_assignee');
            $table->timestamp('kitchen_started_at')->nullable()->after('dispatch_eta_minutes');
            $table->timestamp('ready_at')->nullable()->after('kitchen_started_at');
            $table->timestamp('out_for_delivery_at')->nullable()->after('ready_at');
            $table->timestamp('completed_at')->nullable()->after('out_for_delivery_at');
            $table->decimal('refunded_amount', 10, 2)->default(0)->after('grand_total');
            $table->string('refund_status', 24)->nullable()->after('maya_payment_status');
            $table->text('refund_note')->nullable()->after('refund_status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'dispatch_assignee',
                'dispatch_eta_minutes',
                'kitchen_started_at',
                'ready_at',
                'out_for_delivery_at',
                'completed_at',
                'refunded_amount',
                'refund_status',
                'refund_note',
            ]);
        });
    }
};

