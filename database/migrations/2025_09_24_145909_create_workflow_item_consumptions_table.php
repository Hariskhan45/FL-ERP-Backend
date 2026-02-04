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
        Schema::create('workflow_item_consumptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('workflow_id');
            $table->unsignedBigInteger('raw_product_id');
            $table->unsignedBigInteger('formula_id')->nullable();
            $table->string('formula_version')->nullable();
            $table->decimal('quantity_consumed', 15, 4);
            $table->boolean('is_extra')->default(false);
            $table->text('extra_note')->nullable();
            $table->timestamps();

            // Foreign key constraints
            $table->foreign('workflow_id')
                  ->references('id')
                  ->on('workflows')
                  ->onDelete('cascade');
                  
            $table->foreign('raw_product_id')
                  ->references('id')
                  ->on('raw_products')
                  ->onDelete('cascade');
                  
            $table->foreign('formula_id')
                  ->references('id')
                  ->on('formulations')
                  ->onDelete('set null');

            // Add indexes for better query performance
            $table->index('workflow_id');
            $table->index('raw_product_id');
            $table->index('formula_id');
            $table->index('is_extra');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workflow_item_consumptions');
    }
};
