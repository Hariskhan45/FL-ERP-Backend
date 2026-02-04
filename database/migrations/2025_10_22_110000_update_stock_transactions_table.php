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
        Schema::table('stock_transactions', function (Blueprint $table) {
            // Make product_id nullable since it might not always be relevant
            $table->foreignId('product_id')->nullable()->change();
            
            // Make stock_type nullable with default value
            $table->string('stock_type')->nullable()->change();
            
            // Make quantity_change nullable with default value
            $table->decimal('quantity_change', 10, 3)->nullable()->change();
            
            // Make transaction_date nullable with default value
            $table->date('transaction_date')->nullable()->change();
            
            // Make narration nullable
            $table->text('narration')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_transactions', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable(false)->change();
            $table->string('stock_type')->nullable(false)->change();
            $table->decimal('quantity_change', 10, 3)->nullable(false)->change();
            $table->date('transaction_date')->nullable(false)->change();
            $table->text('narration')->nullable(false)->change();
        });
    }
};
