<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->decimal('tax_rate', 5, 2)->default(4.00);
            $table->decimal('ml_classic_fee_rate', 5, 2)->default(12.00);
            $table->decimal('ml_premium_fee_rate', 5, 2)->default(17.00);
            $table->decimal('ml_free_shipping_threshold', 10, 2)->default(79.00);
            $table->decimal('ml_fixed_fee_below_threshold', 10, 2)->default(6.50);
            $table->decimal('ml_free_shipping_cost', 10, 2)->default(21.00);
            $table->decimal('default_packaging_cost', 10, 2)->default(1.50);
            $table->decimal('default_target_margin', 5, 2)->default(15.00);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('cost_price', 12, 2)->nullable();
            $table->decimal('shipping_cost', 10, 2)->nullable();
            $table->decimal('packaging_cost', 10, 2)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn([
                'cost_price',
                'shipping_cost',
                'packaging_cost',
            ]);
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn([
                'tax_rate',
                'ml_classic_fee_rate',
                'ml_premium_fee_rate',
                'ml_free_shipping_threshold',
                'ml_fixed_fee_below_threshold',
                'ml_free_shipping_cost',
                'default_packaging_cost',
                'default_target_margin',
            ]);
        });
    }
};
