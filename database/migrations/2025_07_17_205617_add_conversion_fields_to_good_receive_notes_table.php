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
            $table->unsignedBigInteger('converted_bill_id')->nullable()->after('status');
            $table->boolean('all_items_converted')->default(false)->after('converted_bill_id');
            
            $table->foreign('converted_bill_id')->references('id')->on('vendor_bills')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('good_receive_notes', function (Blueprint $table) {
            $table->dropForeign(['converted_bill_id']);
            $table->dropColumn(['converted_bill_id', 'all_items_converted']);
        });
    }
};
