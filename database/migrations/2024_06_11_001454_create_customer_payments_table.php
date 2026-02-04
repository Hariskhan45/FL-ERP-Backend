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
        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('payment_code')->unique();
            $table->unsignedBigInteger('payment_method_id');
            $table->string('payment_sub_method')->nullable();
            $table->string('transaction_number')->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->string('reference_no')->nullable();
            $table->date('payment_date')->nullable();
            $table->double('total_received')->default(0);
            $table->double('discount_amount')->default(0);
            $table->boolean('is_internal_transfer')->nullable()->default(false);
            $table->unsignedBigInteger('receiving_account_id')->nullable();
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
        Schema::dropIfExists('customer_payments');
    }
};
