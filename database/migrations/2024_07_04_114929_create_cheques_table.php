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
        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('cheque_type')->comment('INWARD/CUSTOMER, OUTWARD/VENDOR');
            $table->morphs('source');
            $table->unsignedBigInteger('payment_id')->nullable()->comment('sale_invoice_payment_id/vendor_bill_payment_id');
            $table->string('cheque_name');
            $table->string('cheque_number');
            $table->unsignedBigInteger('bank_id');
            $table->double('cheque_amount');
            $table->string('cheque_date')->nullable();
            $table->string('pdc_date')->nullable();
            $table->boolean('is_pdc')->default(false)->nullable();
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
        Schema::dropIfExists('sale_invoice_cheques');
    }
};
