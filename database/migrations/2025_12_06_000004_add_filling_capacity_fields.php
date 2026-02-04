<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 9 & 11: Add capacity fields for filling materials and adjusted batch size
 * 
 * This migration adds:
 * - capacity_value and capacity_unit to raw_products for filling materials
 * - adjusted_batch_size to productions for tracking batch size with previous remaining
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Add capacity fields to raw_products for filling materials (Step 11)
        Schema::table('raw_products', function (Blueprint $table) {
            $table->decimal('capacity_value', 10, 3)->nullable()->after('retail_price')
                ->comment('Capacity value for filling materials (e.g., 10 for 10kg drum)');
            $table->string('capacity_unit', 20)->default('kg')->after('capacity_value')
                ->comment('Unit for capacity (kg, L, etc.)');
        });

        // Add adjusted_batch_size to productions (Step 9)
        Schema::table('productions', function (Blueprint $table) {
            $table->decimal('adjusted_batch_size', 15, 4)->nullable()->after('batch_size')
                ->comment('Batch size including previous batch remaining quantity');
            $table->unsignedBigInteger('previous_batch_id')->nullable()->after('adjusted_batch_size')
                ->comment('Reference to previous batch used for remaining quantity');
            $table->decimal('previous_batch_remaining_used', 15, 4)->nullable()->after('previous_batch_id')
                ->comment('Amount of previous batch remaining that was included');
        });

        // Add indexes
        Schema::table('raw_products', function (Blueprint $table) {
            $table->index(['product_type', 'capacity_value'], 'idx_raw_products_filling_capacity');
        });

        Schema::table('productions', function (Blueprint $table) {
            $table->index('previous_batch_id', 'idx_productions_previous_batch');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            $table->dropIndex('idx_productions_previous_batch');
            $table->dropColumn([
                'adjusted_batch_size',
                'previous_batch_id',
                'previous_batch_remaining_used',
            ]);
        });

        Schema::table('raw_products', function (Blueprint $table) {
            $table->dropIndex('idx_raw_products_filling_capacity');
            $table->dropColumn([
                'capacity_value',
                'capacity_unit',
            ]);
        });
    }
};
