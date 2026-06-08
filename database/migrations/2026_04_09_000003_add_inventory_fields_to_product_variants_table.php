<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->boolean('track_stock')->default(false)->after('is_active');
            $table->integer('stock_on_hand')->default(0)->after('track_stock');
            $table->unsignedInteger('low_stock_threshold')->default(5)->after('stock_on_hand');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn(['track_stock', 'stock_on_hand', 'low_stock_threshold']);
        });
    }
};

