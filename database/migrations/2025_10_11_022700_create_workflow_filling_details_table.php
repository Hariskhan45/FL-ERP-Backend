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
        Schema::create('workflow_filling_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workflow_id')->constrained('workflows')->onDelete('cascade');
            $table->foreignId('workflow_item_consumption_id')->nullable()->constrained('workflow_item_consumptions')->onDelete('set null');
            $table->foreignId('packaging_item_id')->constrained('raw_products')->onDelete('restrict');
            $table->decimal('capacity_per_item', 10, 4)->comment('Capacity per packaging item in kg');
            $table->integer('items_used')->comment('Number of packaging items used');
            $table->decimal('total_material_kg', 10, 4)->comment('Total material weight in kg');
            $table->decimal('total_material_cost', 12, 2)->comment('Total material cost');
            $table->decimal('material_cost_per_item', 12, 2)->comment('Material cost per packaged item');
            $table->decimal('packaging_charge', 12, 2)->comment('Packaging cost per item');
            $table->decimal('total_cost_per_item', 12, 2)->comment('Total cost per item (material + packaging)');
            $table->decimal('total_filling_cost', 12, 2)->comment('Total filling cost');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_filling_details');
    }
};
