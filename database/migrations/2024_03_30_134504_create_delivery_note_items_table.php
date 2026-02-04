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
        Schema::create('delivery_note_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->foreignId('delivery_note_id')->nullable()->constrained('delivery_notes')->cascadeOnDelete();
            $table->unsignedBigInteger('quotation_id')->nullable();
            $table->unsignedBigInteger('production_id')->nullable();
            $table->string('batch_number')->nullable();
            $table->unsignedBigInteger('product_assembly_id')->nullable();
            $table->unsignedBigInteger('raw_product_id')->nullable();
            $table->double('capacity')->default(0);
            $table->double('quantity')->default(0);
            $table->double('delivered_quantity')->default(0);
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
        Schema::dropIfExists('delivery_note_items');
    }
};
