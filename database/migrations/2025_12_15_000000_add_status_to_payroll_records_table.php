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
        Schema::table('payroll_records', function (Blueprint $table) {
            $table->enum('status', ['draft', 'approved', 'processed', 'paid', 'cancelled'])
                  ->default('draft')
                  ->after('net_salary');
            
            $table->boolean('is_bulk_generated')->default(false)->after('status');
            
            // Add indexes for better performance
            $table->index('status', 'idx_payroll_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_records', function (Blueprint $table) {
            $table->dropIndex('idx_payroll_status');
            $table->dropColumn('is_bulk_generated');
            $table->dropColumn('status');
        });
    }
};
