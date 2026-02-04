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
            $table->boolean('is_grn_based')->default(false)->comment('Whether this bill is based on GRN');
            $table->boolean('skip_stock_update')->default(false)->comment('Skip stock updates when true');
            $table->boolean('skip_accounting_transaction')->default(false)->comment('Skip accounting transactions when true');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->dropColumn(['is_grn_based', 'skip_stock_update', 'skip_accounting_transaction']);
        });
    }
};
