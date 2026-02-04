<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Purpose: Track which batches are used when selling formula-based products.
     * This is internal tracking only - hidden from user, used for FIFO allocation.
     */
    public function up(): void
    {
        Schema::create('sale_item_batch_allocations', function (Blueprint $table) {
            $table->id();
            
            // Company and Branch for multi-tenancy
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            
            // Foreign keys
            $table->unsignedBigInteger('sale_invoice_item_id');
            $table->unsignedBigInteger('production_id')->comment('Which batch/production');
            $table->unsignedBigInteger('formula_id');
            
            // Allocation tracking
            $table->decimal('allocated_quantity', 10, 3)->comment('How many drums from this batch');
            $table->string('allocated_unit', 50)->default('DRUM')->comment('e.g., DRUM, KG, LTR');
            
            // Audit fields
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Indexes for performance
            $table->index('sale_invoice_item_id');
            $table->index('production_id');
            $table->index(['company_id', 'branch_id']);
            
            // Foreign key constraints
            $table->foreign('sale_invoice_item_id')
                  ->references('id')
                  ->on('sale_invoice_items')
                  ->onDelete('cascade');
                  
            $table->foreign('production_id')
                  ->references('id')
                  ->on('productions')
                  ->onDelete('cascade');
                  
            $table->foreign('formula_id')
                  ->references('id')
                  ->on('formulations')
                  ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_item_batch_allocations');
    }
};
