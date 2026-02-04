<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Step 1: Add temporary enum column
        Schema::table('customer_payment_items', function (Blueprint $table) {
            $table->enum('is_paid_temp', ['pending', 'partial', 'completed'])
                  ->default('pending')
                  ->after('is_paid');
        });

        // Step 2: Migrate existing boolean data to enum values
        DB::statement("
            UPDATE customer_payment_items 
            SET is_paid_temp = CASE 
                WHEN is_paid = 1 THEN 'completed'
                WHEN is_paid = 0 AND received_amount > 0 AND received_amount < due_amount THEN 'partial'
                ELSE 'pending'
            END
        ");

        // Step 3: Drop the old boolean column
        Schema::table('customer_payment_items', function (Blueprint $table) {
            $table->dropColumn('is_paid');
        });

        // Step 4: Rename the temporary column to is_paid
        Schema::table('customer_payment_items', function (Blueprint $table) {
            $table->renameColumn('is_paid_temp', 'is_paid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Convert back to boolean
        Schema::table('customer_payment_items', function (Blueprint $table) {
            $table->boolean('is_paid_temp')->default(false)->after('is_paid');
        });

        // Migrate enum back to boolean
        DB::statement("
            UPDATE customer_payment_items 
            SET is_paid_temp = CASE 
                WHEN is_paid = 'completed' THEN 1
                ELSE 0
            END
        ");

        // Drop enum column
        Schema::table('customer_payment_items', function (Blueprint $table) {
            $table->dropColumn('is_paid');
        });

        // Rename boolean column back
        Schema::table('customer_payment_items', function (Blueprint $table) {
            $table->renameColumn('is_paid_temp', 'is_paid');
        });
    }
};
