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
            // Add formula_id column (required, foreign key to formulations table)
            $table->unsignedBigInteger('formula_id')->after('product_assembly_id');
            
            // Add version_id column (optional, foreign key to formulation_versions table)
            $table->unsignedBigInteger('version_id')->nullable()->after('formula_id');
            
            // Add pipeline_id column (required, foreign key to pipelines table)
            $table->unsignedBigInteger('pipeline_id')->after('version_id');
            
            // Add current_stage_id column (foreign key to pipeline_stages table)
            $table->unsignedBigInteger('current_stage_id')->nullable()->after('pipeline_id');
            
            // Note: status column already exists in the table, so we don't add it again
            
            // Add foreign key constraints
            $table->foreign('formula_id')
                  ->references('id')
                  ->on('formulations')
                  ->onDelete('cascade');
                  
            $table->foreign('version_id')
                  ->references('id')
                  ->on('formulation_versions')
                  ->onDelete('set null');
                  
            $table->foreign('pipeline_id')
                  ->references('id')
                  ->on('pipelines')
                  ->onDelete('cascade');
                  
            $table->foreign('current_stage_id')
                  ->references('id')
                  ->on('pipeline_stages')
                  ->onDelete('set null');
            
            // Add indexes for better query performance
            $table->index('formula_id');
            $table->index('version_id');
            $table->index('pipeline_id');
            $table->index('current_stage_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('productions', function (Blueprint $table) {
            // Drop foreign key constraints first
            $table->dropForeign(['formula_id']);
            $table->dropForeign(['version_id']);
            $table->dropForeign(['pipeline_id']);
            $table->dropForeign(['current_stage_id']);
            
            // Drop indexes
            $table->dropIndex(['formula_id']);
            $table->dropIndex(['version_id']);
            $table->dropIndex(['pipeline_id']);
            $table->dropIndex(['current_stage_id']);
            
            // Drop columns
            $table->dropColumn([
                'formula_id',
                'version_id',
                'pipeline_id',
                'current_stage_id'
            ]);
        });
    }
};
