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
        Schema::create('product_stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->enum('stock_type', ['raw_product', 'produced_goods', 'finish_goods'])->comment('raw_product, product_goods, finish_goods');
            $table->foreignId('product_assembly_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('batch_number')->nullable();
            $table->foreignId('raw_product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->unsignedBigInteger('sub_unit_id')->nullable();
            $table->double('capacity')->default(0);
            $table->double('quantity')->default(0);
            $table->enum('stock_status', ['in_stock', 'out_of_stock'])->comment('in_stock, out_of_stock');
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
        Schema::dropIfExists('product_stocks');
    }
};
