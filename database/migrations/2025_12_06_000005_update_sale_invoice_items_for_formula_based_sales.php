<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * STEP 17: Update Sale Invoice Items Table Schema
 * 
 * Ensures table can store formula-based sales properly.
 * Adds formula_id and capacity fields for formula-based sales.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sale_invoice_items', function (Blueprint $table) {
     
            // Add capacity fields for formula-based sales
            $table->string('capacity_per_unit', 50)->nullable()->after('capacity')
                ->comment('Capacity label e.g., "10kg/drum", "3.7L"');
            $table->decimal('capacity_value', 10, 3)->nullable()->after('capacity_per_unit')
                ->comment('Numeric capacity value e.g., 10');
            $table->string('capacity_unit', 20)->nullable()->after('capacity_value')
                ->comment('Capacity unit e.g., "kg", "L"');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            // Drop foreign keys first
            $table->dropForeign(['formulation_id']);
            $table->dropForeign(['production_id']);
            $table->dropForeign(['filling_id']);

            // Drop indexes
            $table->dropIndex('idx_sale_invoice_items_formulation');
            $table->dropIndex('idx_sale_invoice_items_production');
            $table->dropIndex('idx_sale_invoice_items_filling');

            // Drop columns
            $table->dropColumn([
                'formulation_id',
                'production_id',
                'filling_id',
                'capacity_per_unit',
                'capacity_value',
                'capacity_unit',
            ]);
        });
    }
};
