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
        Schema::table('employee_attendances', function (Blueprint $table) {
            // Store the roster used when attendance is marked
            $table->unsignedBigInteger('work_roster_id')->nullable()->after('attendance_policy_id');
            // Index to query by roster/date quickly
            $table->index(['work_roster_id', 'attendance_date'], 'idx_roster_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_attendances', function (Blueprint $table) {
            $table->dropIndex('idx_roster_date');
            $table->dropColumn('work_roster_id');
        });
    }
};