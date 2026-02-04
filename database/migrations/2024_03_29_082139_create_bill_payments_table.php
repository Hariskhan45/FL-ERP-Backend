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
        Schema::create('vendor_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('payment_code');
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->string('payment_sub_method')->nullable();
            $table->string('transaction_number')->nullable();
            $table->unsignedBigInteger('vendor_id');
            $table->string('reference_no')->nullable()->comment('cheque number, transaction id, etc');
            $table->string('payment_date')->nullable();
            $table->double('total_paid')->default(0);
//            $table->string('payment_type')->nullable()->comment('Send, Receive');
            $table->boolean('is_internal_transfer')->default(false)->nullable();
            $table->unsignedBigInteger('paying_account_id')->nullable();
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
        Schema::dropIfExists('bill_payments');
    }
};
