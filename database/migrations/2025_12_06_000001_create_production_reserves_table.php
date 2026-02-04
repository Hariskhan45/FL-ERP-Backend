<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Purpose: Store reserved materials when production is initiated,
     * track consumption throughout production lifecycle.
     */
    public function up(): void
    {
        Schema::create('production_reserves', function (Blueprint $table) {
            $table->id();
            
            // Company and Branch for multi-tenancy
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            
            // Foreign keys
            $table->unsignedBigInteger('production_id');
            $table->unsignedBigInteger('formula_id');
            $table->unsignedBigInteger('formula_version_id')->nullable();
            $table->unsignedBigInteger('pipeline_stage_id');
            $table->unsignedBigInteger('raw_product_id');
            
            // Quantity tracking
            $table->decimal('reserved_quantity', 10, 3);
            $table->string('reserved_unit', 50)->comment('e.g., KG, LTR, DRUM');
            $table->decimal('consumed_quantity', 10, 3)->default(0);
            
            // Status tracking
            $table->enum('status', ['reserved', 'partially_consumed', 'fully_consumed', 'released'])
                  ->default('reserved');
            
            // Timestamps for tracking
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            
            // Audit fields
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes for performance
            $table->index('production_id');
            $table->index('status');
            $table->index('raw_product_id');
            $table->index(['company_id', 'branch_id']);
            
            // Foreign key constraints
            $table->foreign('production_id')
                  ->references('id')
                  ->on('productions')
                  ->onDelete('cascade');
                  
            $table->foreign('formula_id')
                  ->references('id')
                  ->on('formulations')
                  ->onDelete('cascade');
                  
            $table->foreign('formula_version_id')
                  ->references('id')
                  ->on('formulation_versions')
                  ->onDelete('set null');
                  
            $table->foreign('pipeline_stage_id')
                  ->references('id')
                  ->on('pipeline_stages')
                  ->onDelete('cascade');
                  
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
        Schema::dropIfExists('production_reserves');
    }
};
