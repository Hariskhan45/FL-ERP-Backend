<?php

use App\Enums\StatusEnum;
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
        Schema::create('debit_note_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('purchase_requisition_id')->nullable();
            $table->unsignedBigInteger('local_purchase_order_id')->nullable();
            $table->unsignedBigInteger('good_receive_note_id')->nullable();
            $table->unsignedBigInteger('vendor_bill_id')->nullable();
            $table->unsignedBigInteger('debit_note_id')->nullable();
            $table->unsignedBigInteger('raw_product_id')->nullable();
            $table->unsignedBigInteger('unit_id')->nullable();
            $table->integer('quantity')->default(1);
            $table->integer('returned_quantity')->default(1);
            $table->double('unit_price')->default(0);
            $table->double('sub_total')->default(0);
            $table->string('discount_type')->nullable()->comment('percentage or fixed');
            $table->double('discount_amount_rate')->default(0);
            $table->double('total_price')->default(0);
            $table->unsignedBigInteger('tax_category_id')->nullable();
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('grand_total')->default(0);
            $table->text('description')->nullable();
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
        Schema::dropIfExists('debit_note_items');
    }
};
