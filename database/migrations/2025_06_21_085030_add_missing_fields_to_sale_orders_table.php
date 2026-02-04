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
            $table->boolean('is_overall_discount')->default(false)->after('discount_amount');
            $table->integer('delivery_due_in_days')->nullable()->after('delivery_date');
            $table->date('delivery_due_date')->nullable()->after('delivery_due_in_days');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_orders', function (Blueprint $table) {
            $table->dropColumn([
                'is_overall_discount',
                'delivery_due_in_days',
                'delivery_due_date'
            ]);
        });
    }
};
