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
        Schema::create('sale_order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('sale_order_id')->constrained();
            $table->integer('order_for')->nullable()->comment('1=finish goods, 2=raw material, 3=miscellaneous');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('product_assembly_id')->nullable();
            $table->unsignedBigInteger('raw_product_id')->nullable();
            $table->double('capacity')->nullable();
            $table->double('quantity')->default(0);
            $table->double('delivered_quantity')->default(0);
            $table->double('sale_price')->default(0);
            $table->double('discount_amount')->default(0);
            $table->double('sub_total')->default(0);
            $table->unsignedBigInteger('tax_category_id')->nullable();
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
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
        Schema::dropIfExists('sale_order_items');
    }
};
