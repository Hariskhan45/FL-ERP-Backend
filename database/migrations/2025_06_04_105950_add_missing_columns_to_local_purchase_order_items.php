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
        Schema::table('local_purchase_order_items', function (Blueprint $table) {
            // Make raw_product_id and unit_id nullable since we're using different structure
            $table->unsignedBigInteger('raw_product_id')->nullable()->change();
            $table->unsignedBigInteger('unit_id')->nullable()->change();
            
            // Drop foreign key constraints temporarily to allow nulls
            $table->dropForeign(['raw_product_id']);
            $table->dropForeign(['unit_id']);
            
            // Add foreign keys back as nullable
            $table->foreign('raw_product_id')->references('id')->on('raw_products')->onDelete('set null');
            $table->foreign('unit_id')->references('id')->on('units')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_order_items', function (Blueprint $table) {
            // Revert back to non-nullable
            $table->dropForeign(['raw_product_id']);
            $table->dropForeign(['unit_id']);
            
            $table->unsignedBigInteger('raw_product_id')->nullable(false)->change();
            $table->unsignedBigInteger('unit_id')->nullable(false)->change();
            
            $table->foreign('raw_product_id')->references('id')->on('raw_products');
            $table->foreign('unit_id')->references('id')->on('units');
        });
    }
};
