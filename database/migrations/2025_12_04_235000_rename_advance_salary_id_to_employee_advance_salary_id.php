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
        Schema::table('employee_advance_salary_details', function (Blueprint $table) {
            if (Schema::hasColumn('employee_advance_salary_details', 'employee_advance_salary_id') && !Schema::hasColumn('employee_advance_salary_details', 'employee_advance_salary_id')) {
                $table->renameColumn('employee_advance_salary_id', 'employee_advance_salary_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_advance_salary_details', function (Blueprint $table) {
             if (Schema::hasColumn('employee_advance_salary_details', 'employee_advance_salary_id') && !Schema::hasColumn('employee_advance_salary_details', 'advance_salary_id')) {
                $table->renameColumn('employee_advance_salary_id', 'employee_advance_salary_id');
            }
        });
    }
};
