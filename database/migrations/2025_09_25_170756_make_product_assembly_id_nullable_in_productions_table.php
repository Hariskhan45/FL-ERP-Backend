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
        Schema::table('productions', function (Blueprint $table) {
            // Drop the existing foreign key constraint
            $table->dropForeign(['product_assembly_id']);
            
            // Make the column nullable
            $table->foreignId('product_assembly_id')->nullable()->change();
            
            // Re-add the foreign key constraint with nullable support
            $table->foreign('product_assembly_id')
                  ->references('id')
                  ->on('product_assemblies')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            // Drop the nullable foreign key constraint
            $table->dropForeign(['product_assembly_id']);
            
            // Make the column non-nullable again
            $table->foreignId('product_assembly_id')->change();
            
            // Re-add the original foreign key constraint
            $table->foreign('product_assembly_id')
                  ->references('id')
                  ->on('product_assemblies')
                  ->onDelete('cascade');
        });
    }
};
