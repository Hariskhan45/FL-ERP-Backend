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
        Schema::table('workflow_item_consumptions', function (Blueprint $table) {
            // Drop the existing foreign key constraint
            $table->dropForeign(['raw_product_id']);
        });
        
        Schema::table('workflow_item_consumptions', function (Blueprint $table) {
            // Make raw_product_id nullable to allow formulation consumption
            $table->unsignedBigInteger('raw_product_id')->nullable()->change();
            
            // Re-add the foreign key constraint with nullable support
            $table->foreign('raw_product_id')
                  ->references('id')
                  ->on('raw_products')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('workflow_item_consumptions', function (Blueprint $table) {
            // Drop the foreign key
            $table->dropForeign(['raw_product_id']);
        });
        
        Schema::table('workflow_item_consumptions', function (Blueprint $table) {
            // Restore to not nullable
            $table->unsignedBigInteger('raw_product_id')->nullable(false)->change();
            
            // Re-add the foreign key constraint
            $table->foreign('raw_product_id')
                  ->references('id')
                  ->on('raw_products')
                  ->onDelete('cascade');
        });
    }
};
