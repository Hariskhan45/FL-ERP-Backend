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
        Schema::create('raw_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->string('branch_id')->nullable();
            $table->string('item_code')->unique();
            $table->string('title');
            $table->unsignedBigInteger('raw_product_category_id')->nullable();
            $table->string('product_type')->default('raw_material');
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sub_unit_id')->constrained('units')->cascadeOnDelete();
            $table->text('purchase_description')->nullable();
            $table->decimal('value_per_unit', 10, 6)->default(0);
            $table->string('valuation_method')->default('fifo');
            $table->integer('min_stock_level')->default(0);
            $table->integer('opening_stock')->default(0);
            $table->decimal('opening_stock_unit_balance', 10, 6)->default(0);
            $table->double('opening_stock_total_balance')->default(0);
            $table->decimal('retail_price', 10, 6)->default(0);
            $table->boolean('is_archived')->default(false);
            $table->text('sale_description')->nullable();
            $table->unsignedBigInteger('image_id')->nullable();
            $table->boolean('is_active')->default(true);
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
        Schema::dropIfExists('raw_products');
    }
};
