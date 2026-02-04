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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('customer_code')->nullable();
            $table->unsignedBigInteger('customer_type_id')->nullable();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            $table->double('opening_balance')->default(0);
            $table->integer('due_in_days')->default(1);
            $table->string('tax_registration')->nullable();
            $table->string('website')->nullable();
            $table->double('credit_limit')->default(0);
            $table->boolean('allow_invoice_more_than_credit')->default(false);
            $table->boolean('is_vendor')->default(false);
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
        Schema::dropIfExists('customers');
    }
};
