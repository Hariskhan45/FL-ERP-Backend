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
        Schema::table('good_receive_notes', function (Blueprint $table) {
            $table->unsignedBigInteger('un_earned_income_account_id')->nullable();
            $table->unsignedBigInteger('cost_of_goods_sold_account_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('good_receive_notes', function (Blueprint $table) {
            //
        });
    }
};
