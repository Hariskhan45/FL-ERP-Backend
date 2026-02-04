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
            $table->unsignedBigInteger('received_by_id')->nullable();
            $table->foreign('received_by_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['received_by_id']);
            $table->dropColumn('received_by_id');
        });
    }
};
