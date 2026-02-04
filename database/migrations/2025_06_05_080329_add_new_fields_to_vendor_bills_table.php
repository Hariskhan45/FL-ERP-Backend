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
        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->string('pr_number')->nullable()->after('bill_reference');
            $table->string('po_number')->nullable()->after('pr_number');
            $table->string('currency')->nullable()->after('po_number');
            $table->string('requested_by')->nullable()->after('currency');
            $table->boolean('is_overall_discount')->default(false)->after('requested_by');
            $table->decimal('discount_amount', 10, 2)->default(0)->after('is_overall_discount');
            $table->integer('payment_terms_days')->nullable()->after('discount_amount');
            $table->string('location')->nullable()->after('payment_terms_days');
            $table->string('received_by')->nullable()->after('location');
            $table->string('delivered_by')->nullable()->after('received_by');
            $table->string('shipping_method')->nullable()->after('delivered_by');
            $table->text('delivery_instructions')->nullable()->after('shipping_method');
            $table->string('vendor_type')->nullable()->after('vendor_representative_id');
            $table->string('vendor_name')->nullable()->after('vendor_type');
            $table->string('vendor_email')->nullable()->after('vendor_name');
            $table->string('vendor_phone')->nullable()->after('vendor_email');
            $table->string('vendor_trn')->nullable()->after('vendor_phone');
            $table->unsignedBigInteger('vendor_country_id')->nullable()->after('vendor_trn');
            $table->unsignedBigInteger('vendor_state_id')->nullable()->after('vendor_country_id');
            $table->unsignedBigInteger('vendor_city_id')->nullable()->after('vendor_state_id');
            $table->text('vendor_address')->nullable()->after('vendor_city_id');
            $table->string('vendor_postal_code')->nullable()->after('vendor_address');
            $table->text('good_receive_note_ids')->nullable()->after('vendor_postal_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_bills', function (Blueprint $table) {
            $table->dropColumn([
                'pr_number',
                'po_number',
                'currency',
                'requested_by',
                'is_overall_discount',
                'discount_amount',
                'payment_terms_days',
                'location',
                'received_by',
                'delivered_by',
                'shipping_method',
                'delivery_instructions',
                'vendor_type',
                'vendor_name',
                'vendor_email',
                'vendor_phone',
                'vendor_trn',
                'vendor_country_id',
                'vendor_state_id',
                'vendor_city_id',
                'vendor_address',
                'vendor_postal_code',
                'good_receive_note_ids'
            ]);
        });
    }
};
