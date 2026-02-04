<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * Adds batch-specific fields to sale_invoice_items for proper stock tracking
     * when selling finished goods from specific batches.
     */
    public function up(): void
    {
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            // Add filling_id to track which filling record the item came from
            $table->unsignedBigInteger('filling_id')->nullable()->after('formulation_id');
            $table->foreign('filling_id')->references('id')->on('fillings')->onDelete('set null');
            
            // Add production_id to track which production batch the item came from
            $table->unsignedBigInteger('production_id')->nullable()->after('filling_id');
            $table->foreign('production_id')->references('id')->on('productions')->onDelete('set null');
            
            // Add batch_number for direct batch reference (rename batch_numbers to batch_number for clarity)
            // Note: batch_numbers column already exists, we'll use it for batch tracking
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_invoice_items', function (Blueprint $table) {
            $table->dropForeign(['filling_id']);
            $table->dropColumn('filling_id');
            
            $table->dropForeign(['production_id']);
            $table->dropColumn('production_id');
        });
    }
};
