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
        Schema::table('vendor_bill_items', function (Blueprint $table) {
            $table->unsignedBigInteger('grn_id')->nullable()->comment('Reference to Good Receive Note');
            $table->foreign('grn_id')->references('id')->on('good_receive_notes')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_bill_items', function (Blueprint $table) {
            $table->dropForeign(['grn_id']);
            $table->dropColumn('grn_id');
        });
    }
}; 