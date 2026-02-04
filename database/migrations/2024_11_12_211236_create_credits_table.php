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
        Schema::create('credits', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('source');
            $table->enum('credit_through', ['vendor', 'customer', 'employee', 'client', 'other'])->nullable();
            $table->double('amount')->default(0);
            $table->enum('type', ['added', 'used']);
            $table->nullableMorphs('transaction_source');
            $table->enum('transaction_through', ['sale_invoice', 'vendor_bill', 'opening_balance', 'general_payment_voucher', 'general_receipt_voucher'])->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credits');
    }
};
