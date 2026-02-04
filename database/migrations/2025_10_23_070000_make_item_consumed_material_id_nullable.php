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
        Schema::table('item_consumed', function (Blueprint $table) {
            // Drop the existing foreign key constraint
            $table->dropForeign(['material_id']);
            
            // Make material_id nullable and remove the foreign key constraint
            // This allows material_id to reference either raw_products or formulations
            $table->unsignedBigInteger('material_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('item_consumed', function (Blueprint $table) {
            // Restore the foreign key constraint
            $table->unsignedBigInteger('material_id')->nullable(false)->change();
            $table->foreign('material_id')->references('id')->on('raw_products')->onDelete('cascade');
        });
    }
};
