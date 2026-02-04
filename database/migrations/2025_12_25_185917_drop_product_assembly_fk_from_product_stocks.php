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
            // Drop the foreign key constraint
            $table->dropForeign(['product_assembly_id']);

            // Note: product_assembly_id column remains but without FK constraint
            // This allows us to store formulation IDs or product assembly IDs
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_stocks', function (Blueprint $table) {
            // Re-add the foreign key constraint
            $table->foreign('product_assembly_id')
                  ->references('id')
                  ->on('product_assemblies')
                  ->onDelete('cascade');
        });
    }
};
