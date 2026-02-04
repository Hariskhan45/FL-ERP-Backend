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
        Schema::table('work_roster_employees', function (Blueprint $table) {
            $table->unique(['work_roster_id', 'employee_id'], 'uq_work_roster_employee_once');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('work_roster_employees', function (Blueprint $table) {
            $table->dropUnique('uq_work_roster_employee_once');
        });
    }
};


