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
            // Add foreign key columns for linking to actual PO and PR records
            $table->unsignedBigInteger('pr_id')->nullable()->after('bill_reference');
            $table->unsignedBigInteger('po_id')->nullable()->after('pr_id');
            
            // Add JSON columns to store full PO/PR objects for linking items
            $table->json('selected_pr')->nullable()->after('terms_conditions');
            $table->json('selected_lpo')->nullable()->after('selected_pr');
            
            // Add foreign key constraints
            $table->foreign('pr_id')->references('id')->on('purchase_requisitions')->onDelete('set null');
            $table->foreign('po_id')->references('id')->on('local_purchase_orders')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_bills', function (Blueprint $table) {
            // Drop foreign key constraints first
            $table->dropForeign(['pr_id']);
            $table->dropForeign(['po_id']);
            
            // Drop columns
            $table->dropColumn(['pr_id', 'po_id', 'selected_pr', 'selected_lpo']);
        });
    }
}; 