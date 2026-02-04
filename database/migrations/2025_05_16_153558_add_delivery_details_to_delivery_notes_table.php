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
        Schema::table('delivery_notes', function (Blueprint $table) {
            $table->string('received_by')->nullable()->after('delivery_due_date');
            $table->unsignedBigInteger('delivery_country_id')->nullable()->after('received_by');
            $table->unsignedBigInteger('delivery_state_id')->nullable()->after('delivery_country_id');
            $table->unsignedBigInteger('delivery_city_id')->nullable()->after('delivery_state_id');
            $table->string('delivery_address')->nullable()->after('delivery_city_id');
            $table->string('delivery_zip_code')->nullable()->after('delivery_address');
            $table->string('shipping_terms')->nullable()->after('delivery_zip_code');
            $table->string('shipping_method')->nullable()->after('shipping_terms');
            
            // Add foreign key constraints
            $table->foreign('delivery_country_id')->references('id')->on('countries')->onDelete('set null');
            $table->foreign('delivery_state_id')->references('id')->on('states')->onDelete('set null');
            $table->foreign('delivery_city_id')->references('id')->on('cities')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('delivery_notes', function (Blueprint $table) {
            $table->dropForeign(['delivery_country_id']);
            $table->dropForeign(['delivery_state_id']);
            $table->dropForeign(['delivery_city_id']);
            
            $table->dropColumn([
                'received_by',
                'delivery_country_id',
                'delivery_state_id',
                'delivery_city_id',
                'delivery_address',
                'delivery_zip_code',
                'shipping_terms',
                'shipping_method'
            ]);
        });
    }
};
