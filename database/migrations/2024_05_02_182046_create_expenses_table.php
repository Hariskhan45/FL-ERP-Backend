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
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('expense_code')->unique();
            $table->string('ref_no')->nullable();
            $table->string('payment_method')->nullable()->comment('cash, cheque, bank transfer, etc');
            $table->string('paid_to')->nullable()->comment('employee, vendor, customer, unknown etc');
            $table->unsignedBigInteger('paid_to_id')->nullable()->comment('employee id, vendor representative id, customer contact person id, null etc');
//            $table->string('expense_name');
//            $table->foreignId('account_id')->constrained('accounts');
//            $table->double('amount', 15, 2);
            $table->string('description')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
