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
        Schema::table('sale_orders', function (Blueprint $table) {
            $table->boolean('is_same_as_customer')->default(0)->after('customer_address');
            $table->string('received_by')->nullable()->after('is_same_as_customer');
            $table->unsignedBigInteger('delivery_country_id')->nullable()->after('received_by');
            $table->unsignedBigInteger('delivery_state_id')->nullable()->after('delivery_country_id');
            $table->unsignedBigInteger('delivery_city_id')->nullable()->after('delivery_state_id');
            $table->string('delivery_address')->nullable()->after('delivery_city_id');
            $table->string('delivery_zip_code')->nullable()->after('delivery_address');
            $table->string('shipping_terms')->nullable()->after('delivery_zip_code');
            $table->string('shipping_method')->nullable()->after('shipping_terms');
            $table->date('delivery_date')->nullable()->after('shipping_method');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_orders', function (Blueprint $table) {
            $table->dropColumn([
                'is_same_as_customer',
                'received_by',
                'delivery_country_id',
                'delivery_state_id',
                'delivery_city_id',
                'delivery_address',
                'delivery_zip_code',
                'shipping_terms',
                'shipping_method',
                'delivery_date'
            ]);
        });
    }
};
