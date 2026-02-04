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
        Schema::table('employee_advance_salaries', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected'])
                  ->default('pending')
                  ->after('remarks');
            
            // Add indexes for better performance
            $table->index('status', 'idx_advance_salary_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_advance_salaries', function (Blueprint $table) {
            $table->dropIndex('idx_advance_salary_status');
            $table->dropColumn('status');
        });
    }
};
