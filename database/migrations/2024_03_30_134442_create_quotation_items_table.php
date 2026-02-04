<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('quotation_id')->nullable()->constrained('quotations')->cascadeOnDelete();
            $table->foreignId('product_assembly_id')->nullable()->constrained('product_assemblies')->cascadeOnDelete();
            $table->foreignId('raw_product_id')->nullable()->constrained('raw_products')->cascadeOnDelete();
            $table->double('capacity')->default(0);
            $table->double('quantity')->default(0);
            $table->double('sale_price')->default(0);
            $table->unsignedBigInteger('tax_category_id')->nullable();
            $table->double('tax_rate')->default(0)->nullable();
            $table->double('tax_amount')->default(0)->nullable();
            $table->double('grand_total')->default(0);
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
        Schema::dropIfExists('quotation_items');
    }
};
