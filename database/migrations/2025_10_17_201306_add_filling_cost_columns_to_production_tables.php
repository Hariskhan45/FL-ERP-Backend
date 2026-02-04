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
        // Add columns to production_stage_consumptions table
        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            $table->decimal('capacity', 10, 3)->nullable()->after('quantity');
            $table->integer('quantity_items')->nullable()->after('capacity');
            $table->boolean('use_consumed_quantity')->default(true)->after('quantity_items');
            $table->decimal('capacity_per_item', 10, 3)->nullable()->after('use_consumed_quantity');
            $table->integer('number_of_items')->nullable()->after('capacity_per_item');
            $table->decimal('cost_per_kg', 10, 2)->nullable()->after('number_of_items');
            $table->decimal('division_quantity', 10, 3)->nullable()->after('cost_per_kg');
        });

        // Add columns to productions table
        Schema::table('productions', function (Blueprint $table) {
            $table->boolean('use_consumed_quantity_calculation')->default(true)->after('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove columns from production_stage_consumptions table
        Schema::table('production_stage_consumptions', function (Blueprint $table) {
            $table->dropColumn([
                'capacity',
                'quantity_items',
                'use_consumed_quantity',
                'capacity_per_item',
                'number_of_items',
                'cost_per_kg',
                'division_quantity'
            ]);
        });

        // Remove columns from productions table
        Schema::table('productions', function (Blueprint $table) {
            $table->dropColumn('use_consumed_quantity_calculation');
        });
    }
};
