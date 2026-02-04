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
        Schema::table('good_receive_note_items', function (Blueprint $table) {
            $table->unsignedBigInteger('local_purchase_order_item_id')->nullable()->after('local_purchase_order_id');
            $table->foreign('local_purchase_order_item_id')->references('id')->on('local_purchase_order_items')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('good_receive_note_items', function (Blueprint $table) {
            $table->dropForeign(['local_purchase_order_item_id']);
            $table->dropColumn('local_purchase_order_item_id');
        });
    }
};
