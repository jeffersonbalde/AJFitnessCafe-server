<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_method', 32)->nullable()->after('status');
            $table->string('maya_checkout_id', 64)->nullable()->after('payment_method');
            $table->string('maya_payment_id', 128)->nullable()->after('maya_checkout_id');
            $table->string('maya_payment_status', 64)->nullable()->after('maya_payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'payment_method',
                'maya_checkout_id',
                'maya_payment_id',
                'maya_payment_status',
            ]);
        });
    }
};

