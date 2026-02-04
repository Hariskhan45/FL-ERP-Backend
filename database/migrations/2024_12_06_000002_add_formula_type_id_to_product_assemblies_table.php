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
        Schema::table('product_assemblies', function (Blueprint $table) {
            // Add formula_type_id column after type column
            $table->unsignedBigInteger('formula_type_id')->nullable()->after('type');
            
            // Add foreign key constraint
            $table->foreign('formula_type_id')
                  ->references('id')
                  ->on('formula_types')
                  ->onDelete('set null');
            
            // Add index for better query performance
            $table->index('formula_type_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_assemblies', function (Blueprint $table) {
            // Drop foreign key constraint first
            $table->dropForeign(['formula_type_id']);
            
            // Drop index
            $table->dropIndex(['formula_type_id']);
            
            // Drop the column
            $table->dropColumn('formula_type_id');
        });
    }
};