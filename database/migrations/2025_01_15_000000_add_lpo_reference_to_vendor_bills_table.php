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
        Schema::table('vendor_bills', function (Blueprint $table) {
            // Add reference to LPO in vendor_bills table
            $table->unsignedBigInteger('local_purchase_order_id')->nullable()->after('po_id');
            $table->foreign('local_purchase_order_id')->references('id')->on('local_purchase_orders')->onDelete('set null');
        });

        Schema::table('local_purchase_orders', function (Blueprint $table) {
            // Add conversion tracking
            $table->timestamp('converted_to_bill_at')->nullable()->after('status');
            $table->unsignedBigInteger('converted_bill_id')->nullable()->after('converted_to_bill_at');
            $table->foreign('converted_bill_id')->references('id')->on('vendor_bills')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['converted_bill_id']);
            $table->dropColumn(['converted_to_bill_at', 'converted_bill_id']);
        });

        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->dropForeign(['local_purchase_order_id']);
            $table->dropColumn('local_purchase_order_id');
        });
    }
}; 