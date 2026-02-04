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
            // Drop existing columns that need to be changed
            $table->dropColumn(['in_time', 'out_time', 'status', 'remarks']);
        });

        Schema::table('employee_attendances', function (Blueprint $table) {
            // Add attendance_policy_id foreign key
            $table->foreignId('attendance_policy_id')->after('user_id')->constrained('attendance_policies')->cascadeOnDelete();
            
            // Add new datetime columns for check in/out
            $table->dateTime('check_in_time')->nullable()->after('attendance_date');
            $table->dateTime('check_out_time')->nullable()->after('check_in_time');
            
            // Add new attendance status enum
            $table->enum('attendance_status', ['on-time', 'late', 'early'])->default('on-time')->after('check_out_time');
            
            // Add overtime hours
            $table->decimal('overtime_hours', 4, 2)->default(0.00)->after('attendance_status');
            
            // Add notes field (renamed from remarks)
            $table->text('notes')->nullable()->after('overtime_hours');
            
            // Add unique constraint for user_id and attendance_date
            $table->unique(['user_id', 'attendance_date'], 'unique_user_date');
            
            // Add indexes for better performance
            $table->index(['user_id', 'attendance_date'], 'idx_user_date');
            $table->index(['attendance_policy_id', 'attendance_date'], 'idx_policy_date');
            $table->index('attendance_status', 'idx_attendance_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employee_attendances', function (Blueprint $table) {
            // Drop new columns and constraints
            $table->dropUnique('unique_user_date');
            $table->dropIndex('idx_user_date');
            $table->dropIndex('idx_policy_date');
            $table->dropIndex('idx_attendance_status');
            
            $table->dropForeign(['attendance_policy_id']);
            $table->dropColumn([
                'attendance_policy_id',
                'check_in_time',
                'check_out_time',
                'attendance_status',
                'overtime_hours',
                'notes'
            ]);
        });

        Schema::table('employee_attendances', function (Blueprint $table) {
            // Restore original columns
            $table->time('in_time')->nullable();
            $table->time('out_time')->nullable();
            $table->enum('status', ['present', 'absent', 'half_day', 'late', 'early'])->default('present');
            $table->text('remarks')->nullable();
        });
    }
};