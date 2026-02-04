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
        Schema::create('general_receipt_voucher_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('general_payment_voucher_id');
            $table->unsignedBigInteger('expanse_account_id');
            $table->string('received_for')->nullable();
            $table->double('quantity')->default(0);
            $table->double('amount')->default(0);
            $table->double('sub_total')->default(0);
            $table->double('discount')->default(0);
            $table->boolean('has_tax')->default(false);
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
        Schema::dropIfExists('general_receipt_voucher_items');
    }
};
