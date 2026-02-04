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
            $table->boolean('is_delivery_note_based')->default(false)->after('is_revised')->comment('Flag to indicate if invoice is based on delivery notes');
            $table->boolean('skip_stock_update')->default(false)->after('is_delivery_note_based')->comment('Skip stock updates for delivery note based invoices');
            $table->boolean('skip_accounting_transaction')->default(false)->after('skip_stock_update')->comment('Skip specific accounting transactions for delivery note based invoices');
            $table->text('delivery_note_ids')->nullable()->after('skip_accounting_transaction')->comment('JSON array of selected delivery note IDs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_invoices', function (Blueprint $table) {
            $table->dropColumn(['is_delivery_note_based', 'skip_stock_update', 'skip_accounting_transaction', 'delivery_note_ids']);
        });
    }
};
