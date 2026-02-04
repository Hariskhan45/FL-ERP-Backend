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
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->decimal('hourly_rate', 8, 2)->nullable()->after('contract_type');
            $table->decimal('regular_overtime_rate', 5, 2)->default(50.00)->after('hourly_rate');
            $table->decimal('weekend_overtime_rate', 5, 2)->default(75.00)->after('regular_overtime_rate');
            $table->decimal('max_overtime_rate', 5, 2)->default(100.00)->after('weekend_overtime_rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_contracts', function (Blueprint $table) {
            $table->dropColumn([
                'hourly_rate', 
                'regular_overtime_rate',
                'weekend_overtime_rate',
                'max_overtime_rate'
            ]);
        });
    }
};
