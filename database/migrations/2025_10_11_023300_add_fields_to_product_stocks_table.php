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
        Schema::table('product_stocks', function (Blueprint $table) {
            // Update stock_type enum to include new types
            $table->dropColumn('stock_type');
        });

        Schema::table('product_stocks', function (Blueprint $table) {
            $table->enum('stock_type', [
                'raw_product',
                'produced_goods',
                'finish_goods',
                'finished_goods',
                'packing_material',
                'transferred'
            ])->after('branch_id')->comment('Type of stock');

            // Add capacity_unit field
            $table->string('capacity_unit', 20)->nullable()->after('capacity')->comment('Unit of capacity (kg, liter, etc.)');

            // Add unit_price field
            $table->decimal('unit_price', 12, 2)->default(0)->after('capacity_unit')->comment('Cost per unit of packaging');

            // Add production_id field
            $table->foreignId('production_id')->nullable()->after('batch_number')->constrained('productions')->onDelete('set null');

            // Add notes field
            $table->text('notes')->nullable()->after('stock_status')->comment('Additional notes about stock');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_stocks', function (Blueprint $table) {
            $table->dropColumn(['capacity_unit', 'unit_price', 'production_id', 'notes']);
            $table->dropColumn('stock_type');
        });

        Schema::table('product_stocks', function (Blueprint $table) {
            $table->enum('stock_type', ['raw_product', 'produced_goods', 'finish_goods'])
                ->after('branch_id')
                ->comment('raw_product, product_goods, finish_goods');
        });
    }
};
