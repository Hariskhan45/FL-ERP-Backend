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
        Schema::table('accounts', function (Blueprint $table) {
            // Add total_debit and total_credit columns after current_balance
            $table->double('total_debit', 15, 2)->default(0.00)->after('current_balance');
            $table->double('total_credit', 15, 2)->default(0.00)->after('total_debit');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->dropColumn(['total_debit', 'total_credit']);
        });
    }
};
