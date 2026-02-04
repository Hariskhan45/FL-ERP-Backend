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
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('account_number');
            $table->string('account_name');
            $table->string('iban')->nullable();
            $table->string('swift_code')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->foreignId('bank_id')->constrained();
            $table->integer('account_of')->comment('1: Vendor, 2: Customer, 3: Company, 4: Employee, 5:Client, 6:Consultant');
            $table->unsignedBigInteger('account_of_id')->comment('Vendor ID, Customer ID, Company ID, Employee ID, Client ID, Consultant ID');
            $table->boolean('is_active')->default(true);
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
        Schema::dropIfExists('bank_accounts');
    }
};
