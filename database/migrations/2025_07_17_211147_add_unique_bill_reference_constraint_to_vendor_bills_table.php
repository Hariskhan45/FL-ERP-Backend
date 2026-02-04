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
            // Add unique constraint for bill_reference per vendor
            $table->unique(['bill_reference', 'vendor_id'], 'unique_bill_reference_per_vendor');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_bills', function (Blueprint $table) {
            // Drop the unique constraint
            $table->dropUnique('unique_bill_reference_per_vendor');
        });
    }
};
