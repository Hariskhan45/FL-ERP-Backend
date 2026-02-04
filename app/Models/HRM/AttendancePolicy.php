<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendancePolicy extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'working_hours_per_day' => 'decimal:2',
        'working_days_per_week' => 'integer',
        'max_late_arrival_hours' => 'decimal:2',
        'max_early_departure_hours' => 'decimal:2',
        'late_arrival_deduction_hours' => 'decimal:2',
        'regular_overtime_rate' => 'decimal:2',
        'weekend_overtime_rate' => 'decimal:2',
        'holiday_overtime_rate' => 'decimal:2',
        'min_overtime_hours' => 'decimal:2',
        'max_daily_overtime' => 'decimal:2',
        'max_weekly_overtime' => 'decimal:2',
        'mandatory_break_after_hours' => 'decimal:2',
        'default_break_duration_hours' => 'decimal:2',
        'unpaid_break_duration_hours' => 'decimal:2',
        'require_location_check' => 'boolean',
        'allow_remote_work' => 'boolean',
        'require_photo_verification' => 'boolean',
        'annual_leave_days' => 'integer',
        'sick_leave_days' => 'integer',
        'max_consecutive_leave_days' => 'integer',
    ];

    /**
     * Get the employee assignments for this policy.
     */
    public function employeeAssignments(): HasMany
    {
        return $this->hasMany(EmployeePolicyAssignment::class);
    }

    /**
     * Get the active employee assignments for this policy.
     */
    public function activeAssignments(): HasMany
    {
        return $this->hasMany(EmployeePolicyAssignment::class)
            ->where('status', 'active')
            ->where(function ($q) {
                $q->whereNull('end_date')
                    ->orWhere('end_date', '>=', now()->toDateString());
            })
            ->where('start_date', '<=', now()->toDateString());
    }

    /**
     * Get the attendances for this policy.
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(EmployeeAttendance::class);
    }

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Attendance Policy created',
            'updated' => 'Attendance Policy updated',
            'deleted' => 'Attendance Policy deleted',
            'restored' => 'Attendance Policy restored',
            default => parent::getActivityMessage($event),
        };
    }
}
