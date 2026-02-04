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
        Schema::table('quotations', function (Blueprint $table) {
            $table->date('quotation_date')->nullable()->after('delivery_due_date');
            $table->string('po_number')->nullable()->after('quotation_date');
            $table->string('internal_document_no')->nullable()->after('po_number');
            $table->boolean('is_overall_discount')->default(false)->after('internal_document_no');
            $table->string('customer_type')->nullable()->after('is_overall_discount');
            $table->boolean('is_same_as_customer')->default(false)->after('customer_type');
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
        Schema::table('quotations', function (Blueprint $table) {
            $table->dropColumn([
                'quotation_date',
                'po_number',
                'internal_document_no',
                'is_overall_discount',
                'customer_type',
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