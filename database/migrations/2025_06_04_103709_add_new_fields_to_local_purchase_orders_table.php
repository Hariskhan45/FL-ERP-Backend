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
            // Rename lpo_number to po_number if it exists
            if (Schema::hasColumn('local_purchase_orders', 'lpo_number')) {
                $table->renameColumn('lpo_number', 'po_number');
            } else {
                $table->string('po_number', 50)->nullable();
            }
            
            // Add new columns
            $table->string('po_type', 50)->nullable();
            $table->unsignedBigInteger('requested_by_id')->nullable();
            $table->boolean('is_overall_discount')->default(false);
            $table->string('receiving_location')->nullable();
            $table->string('delivered_by')->nullable();
            $table->text('delivery_instructions')->nullable();
            $table->string('shipping_method', 50)->nullable();
            $table->enum('vendor_type', ['existing', 'walk_in'])->default('existing');

            // Walk-in vendor fields
            $table->string('walk_in_name')->nullable();
            $table->string('walk_in_email')->nullable();
            $table->string('walk_in_phone', 50)->nullable();
            $table->string('walk_in_trn', 100)->nullable();
            $table->text('walk_in_address')->nullable();

            // Foreign key constraints
            $table->foreign('requested_by_id')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_orders', function (Blueprint $table) {
            // Drop foreign key first
            $table->dropForeign(['requested_by_id']);
            
            // Drop new columns
            $table->dropColumn([
                'po_type',
                'requested_by_id',
                'is_overall_discount',
                'receiving_location',
                'delivered_by',
                'delivery_instructions',
                'shipping_method',
                'vendor_type',
                'walk_in_name',
                'walk_in_email',
                'walk_in_phone',
                'walk_in_trn',
                'walk_in_address'
            ]);
            
            // Rename po_number back to lpo_number if needed
            if (Schema::hasColumn('local_purchase_orders', 'po_number')) {
                $table->renameColumn('po_number', 'lpo_number');
            }
        });
    }
};
