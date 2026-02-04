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
        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('credit_note_id')->constrained();
            $table->unsignedBigInteger('product_assembly_id')->nullable();
            $table->unsignedBigInteger('filling_id')->nullable();
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->cascadeOnDelete();
            $table->foreignId('delivery_note_id')->nullable()->constrained('delivery_notes')->cascadeOnDelete();
            $table->unsignedBigInteger('sale_invoice_id')->nullable();
            $table->unsignedBigInteger('raw_product_id');
            $table->double('quantity')->default(0);
            $table->double('returned_quantity')->default(0);
            $table->string('batch_number')->nullable();
            $table->double('capacity')->default(0);
            $table->double('retail_price')->default(0);
            $table->unsignedBigInteger('tax_category_id')->nullable();
            $table->double('tax_rate')->default(0)->nullable();
            $table->double('tax_amount')->default(0)->nullable();
            $table->string('discount_type')->default('fixed')->nullable();
            $table->double('discount_amount_rate')->default(0)->nullable();
            $table->double('total_cost')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_note_items');
    }
};
