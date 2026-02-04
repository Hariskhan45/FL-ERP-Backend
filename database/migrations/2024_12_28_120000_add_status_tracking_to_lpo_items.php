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
        Schema::table('local_purchase_order_items', function (Blueprint $table) {
            // Ensure raw_product_id column exists and is properly referenced
            if (!Schema::hasColumn('local_purchase_order_items', 'raw_product_id')) {
                $table->foreignId('raw_product_id')->nullable()->constrained('raw_products')->onDelete('set null');
            }
            
            // Add status tracking to LPO items
            if (!Schema::hasColumn('local_purchase_order_items', 'received_quantity')) {
                $table->decimal('received_quantity', 10, 2)->default(0)->after('quantity');
            }
            
            // Modify status column to use enum if it's not already
            if (Schema::hasColumn('local_purchase_order_items', 'status')) {
                $table->string('status', 20)->default('pending')->change();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('local_purchase_order_items', function (Blueprint $table) {
            if (Schema::hasColumn('local_purchase_order_items', 'received_quantity')) {
                $table->dropColumn('received_quantity');
            }
        });
    }
}; 