<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Creates the batch_sale_prices table to store sale prices for each 
     * production batch's filled items (packaging types).
     */
    public function up(): void
    {
        Schema::create('batch_sale_prices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            
            // Production reference
            $table->unsignedBigInteger('production_id');
            $table->foreign('production_id')->references('id')->on('productions')->onDelete('cascade');
            
            // Batch number for easy reference
            $table->string('batch_number');
            
            // Raw product (packaging material) reference
            $table->unsignedBigInteger('raw_product_id');
            $table->foreign('raw_product_id')->references('id')->on('raw_products')->onDelete('cascade');
            
            // Capacity per unit (e.g., 5kg, 10kg)
            $table->decimal('capacity', 10, 2)->default(0);
            
            // Cost per unit (calculated from production)
            $table->decimal('cost_per_unit', 15, 4)->default(0);
            
            // Sale price set by user
            $table->decimal('sale_price', 15, 4)->default(0);
            
            // Whether sale price has been set
            $table->boolean('is_price_set')->default(false);
            
            // Audit fields
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            
            // Unique constraint: one price per production + packaging type + capacity
            $table->unique(['production_id', 'raw_product_id', 'capacity'], 'batch_sale_prices_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batch_sale_prices');
    }
};
