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
        Schema::create('attendance_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->nullable();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('policy_name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            
            // Working Hours Configuration
            $table->decimal('working_hours_per_day', 5, 2)->default(8.00);
            $table->integer('working_days_per_week')->default(5);
            $table->string('week_starts_on')->default('Monday');
            
            // Late Arrival & Early Departure Rules
            $table->decimal('max_late_arrival_hours', 5, 2)->default(0.25); // 0.25 = 15 minutes
            $table->decimal('max_early_departure_hours', 5, 2)->default(0.25);
            $table->decimal('late_arrival_deduction_hours', 5, 2)->default(0);
            
            // Overtime Configuration
            $table->decimal('regular_overtime_rate', 5, 2)->default(1.5);
            $table->decimal('weekend_overtime_rate', 5, 2)->default(2.0);
            $table->decimal('holiday_overtime_rate', 5, 2)->default(2.5);
            $table->decimal('min_overtime_hours', 5, 2)->default(0.5);
            $table->decimal('max_daily_overtime', 5, 2)->default(4.0);
            $table->decimal('max_weekly_overtime', 5, 2)->default(12.0);
            
            // Break Rules
            $table->decimal('mandatory_break_after_hours', 5, 2)->default(6.0);
            $table->decimal('default_break_duration_hours', 5, 2)->default(1.0);
            $table->decimal('unpaid_break_duration_hours', 5, 2)->default(0.5);
            
            // Location & Security Rules
            $table->boolean('require_location_check')->default(false);
            $table->boolean('allow_remote_work')->default(false);
            $table->boolean('require_photo_verification')->default(false);
            
            // Leave Entitlements
            $table->integer('annual_leave_days')->default(21);
            $table->integer('sick_leave_days')->default(10);
            $table->integer('max_consecutive_leave_days')->default(30);
            
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_policies');
    }
};
