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
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            // Change payment_terms_in_days from integer to string to accommodate text-based payment terms
            $table->string('payment_terms_in_days', 100)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            // Revert back to integer
            $table->integer('payment_terms_in_days')->nullable()->change();
        });
    }
};
