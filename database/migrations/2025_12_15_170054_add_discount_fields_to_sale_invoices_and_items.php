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
        // Add discount fields to sale_invoices table
        Schema::table('sale_invoices', function (Blueprint $table) {
            $table->boolean('is_overall_discount')->default(false)->after('total_amount');
            $table->double('overall_discount_amount')->default(0)->after('is_overall_discount');
            $table->string('overall_discount_type')->default('fixed')->after('overall_discount_amount'); // 'fixed' or 'percentage'
        });

        // Add discount fields to sale_invoice_items table
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            $table->string('discount_type')->default('fixed')->after('discount_amount'); // 'fixed' or 'percentage'
            $table->double('discount_value')->default(0)->after('discount_type'); // Calculated discount amount
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove discount fields from sale_invoices table
        Schema::table('sale_invoices', function (Blueprint $table) {
            $table->dropColumn(['is_overall_discount', 'overall_discount_amount', 'overall_discount_type']);
        });

        // Remove discount fields from sale_invoice_items table
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value']);
        });
    }
};
