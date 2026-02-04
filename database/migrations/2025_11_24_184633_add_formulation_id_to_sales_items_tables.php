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
        $tables = ['quotation_items', 'sale_order_items', 'sale_invoice_items', 'delivery_note_items', 'credit_note_items'];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) {
                    if (!Schema::hasColumn($table->getTable(), 'formulation_id')) {
                        $table->foreignId('formulation_id')->nullable()->after('product_assembly_id')->constrained('formulations')->nullOnDelete();
                    }
                    // Make product_assembly_id nullable to support formulation-only items
                    $table->unsignedBigInteger('product_assembly_id')->nullable()->change();
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = ['quotation_items', 'sale_order_items', 'sale_invoice_items', 'delivery_note_items', 'credit_note_items'];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) {
                    if (Schema::hasColumn($table->getTable(), 'formulation_id')) {
                        $table->dropForeign(['formulation_id']);
                        $table->dropColumn('formulation_id');
                    }
                });
            }
        }
    }
};
