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
            $table->unsignedBigInteger('converted_grn_id')->nullable()->after('converted_bill_id');
            $table->foreign('converted_grn_id')->references('id')->on('good_receive_notes')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['converted_grn_id']);
            $table->dropColumn('converted_grn_id');
        });
    }
};
