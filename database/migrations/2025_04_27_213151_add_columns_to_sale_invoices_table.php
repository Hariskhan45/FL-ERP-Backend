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
        Schema::table('sale_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('quotation_id')->nullable()->after('branch_id');
            $table->boolean('is_overall_discount')->default(0)->after('is_credit_invoice');
            $table->string('customer_type')->nullable()->after('is_overall_discount');
            $table->string('customer_name')->nullable()->after('customer_type');
            $table->string('customer_email')->nullable()->after('customer_name');
            $table->string('customer_phone')->nullable()->after('customer_email');
            $table->string('customer_trn')->nullable()->after('customer_phone');
            $table->string('customer_address')->nullable()->after('customer_trn');
            $table->double('discount_amount')->default(0)->after('customer_address');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_invoices', function (Blueprint $table) {
            //
        });
    }
};
