<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use App\Models\HRM\WorkRoster;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Carbon\Carbon;

class EmployeeAttendance extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['user', 'attendancePolicy'];

    protected $casts = [
        'attendance_date' => 'date',
        'check_in_time' => 'datetime',
        'check_out_time' => 'datetime',
        'overtime_hours' => 'float',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Attendance created',
            'updated' => 'Employee Attendance updated',
            'deleted' => 'Employee Attendance deleted',
            'restored' => 'Employee Attendance restored',
            default => parent::getActivityMessage($event),
        };
    }

    /**
     * Get the user that owns the EmployeeAttendance
     */
    public function user()
    {
        return $this->belongsTo(User::class)->with('employee');
    }

    /**
     * Get the attendance policy for this attendance record
     */
    public function attendancePolicy()
    {
        return $this->belongsTo(AttendancePolicy::class);
    }

    /**
     * Get the work roster linked to this attendance
     */
    public function workRoster()
    {
        return $this->belongsTo(WorkRoster::class, 'work_roster_id', 'id');
    }

    /**
     * Calculate overtime hours based on policy
     */
    public function calculateOvertimeHours(): float
    {
        if (!$this->check_in_time || !$this->check_out_time || !$this->attendancePolicy) {
            return 0.00;
        }

        $checkIn = Carbon::parse($this->check_in_time);
        $checkOut = Carbon::parse($this->check_out_time);
        $totalWorkedHours = $checkOut->diffInHours($checkIn, true);
        
        $policyWorkHours = $this->attendancePolicy->working_hours_per_day;
        $overtimeHours = max(0, $totalWorkedHours - $policyWorkHours);

        return round($overtimeHours, 2);
    }

    /**
     * Determine attendance status based on assigned work shift
     */
    public function determineAttendanceStatus(): string
    {
        if (!$this->attendancePolicy) {
            return 'on-time';
        }

        // Get the employee from the user
        $employee = $this->user->employee ?? null;
        if (!$employee) {
            return 'on-time';
        }

        // Determine which date to use for finding the work shift
        $dateToUse = null;
        if ($this->check_in_time) {
            $checkInDate = Carbon::parse($this->check_in_time);
            $dateToUse = $checkInDate->format('Y-m-d');
        } else {
            $dateToUse = is_object($this->attendance_date)
                ? method_exists($this->attendance_date, 'format')
                    ? $this->attendance_date->format('Y-m-d')
                    : (string) $this->attendance_date
                : (string) $this->attendance_date;
        }

        // Prefer stored roster when present
        $workingShift = null;
        if ($this->work_roster_id) {
            $roster = WorkRoster::with('workingShift')->find($this->work_roster_id);
            if ($roster) {
                $workingShift = $roster->workingShift;
                // Align date to roster date
                $dateToUse = $roster->date;
            }
        }

        // If roster not stored, find roster assignment for the date
        if (!$workingShift) {
            $workRosterEmployee = WorkRosterEmployee::where('employee_id', $employee->id)
                ->whereHas('workRoster', function ($query) use ($dateToUse) {
                    $query->where('date', $dateToUse);
                })
                ->with(['workRoster.workingShift', 'workingShift'])
                ->first();

            if ($workRosterEmployee) {
                $workingShift = $workRosterEmployee->workingShift;
                if (!$workingShift && $workRosterEmployee->workRoster) {
                    $workingShift = $workRosterEmployee->workRoster->workingShift;
                }
            }
        }

        // If no work shift found, try using attendance_date as fallback
        if (!$workingShift) {
            $attendanceDateString = is_object($this->attendance_date)
                ? method_exists($this->attendance_date, 'format')
                    ? $this->attendance_date->format('Y-m-d')
                    : (string) $this->attendance_date
                : (string) $this->attendance_date;
            
            if ($attendanceDateString !== $dateToUse) {
                $workRosterEmployee = WorkRosterEmployee::where('employee_id', $employee->id)
                    ->whereHas('workRoster', function ($query) use ($attendanceDateString) {
                        $query->where('date', $attendanceDateString);
                    })
                    ->with(['workRoster.workingShift', 'workingShift'])
                    ->first();
                
                if ($workRosterEmployee) {
                    $workingShift = $workRosterEmployee->workingShift;
                    if (!$workingShift && $workRosterEmployee->workRoster) {
                        $workingShift = $workRosterEmployee->workRoster->workingShift;
                    }
                    if ($workingShift) {
                        $dateToUse = $attendanceDateString;
                    }
                }
            }
        }

        // Use work shift start time if available, else default 9 AM
        if ($workingShift && $workingShift->start_time) {
            $expectedStartTime = Carbon::parse($dateToUse . ' ' . $workingShift->start_time);
        } else {
            $expectedStartTime = Carbon::parse($dateToUse . ' 09:00:00');
        }

        $maxLateMinutes = (float) $this->attendancePolicy->max_late_arrival_hours * 60;
        $maxEarlyMinutes = (float) $this->attendancePolicy->max_early_departure_hours * 60;

        $wasLate = false;
        if ($this->check_in_time) {
            $checkIn = Carbon::parse($this->check_in_time);
            if ($checkIn->greaterThan($expectedStartTime)) {
                $lateMinutes = $expectedStartTime->diffInMinutes($checkIn);
                if ($lateMinutes > $maxLateMinutes) {
                    $wasLate = true;
                }
            }
        }

        // Prefer "late" over "early" if both conditions could apply
        if ($wasLate) {
            return 'late';
        }

        if ($this->check_out_time) {
            // Use work shift end time if available, otherwise calculate from policy
            if ($workingShift && $workingShift->end_time) {
                $expectedEndTime = Carbon::parse($dateToUse . ' ' . $workingShift->end_time);
            } else {
                $workDayHours = (float) $this->attendancePolicy->working_hours_per_day;
                $wholeHours = (int) floor($workDayHours);
                $remainingMinutes = (int) round(($workDayHours - $wholeHours) * 60);
                $expectedEndTime = (clone $expectedStartTime)->addHours($wholeHours)->addMinutes($remainingMinutes);
            }
            
            $checkOut = Carbon::parse($this->check_out_time);
            if ($checkOut->lessThan($expectedEndTime)) {
                $earlyMinutes = $checkOut->diffInMinutes($expectedEndTime);
                if ($earlyMinutes > $maxEarlyMinutes) {
                    return 'early';
                }
            }
        }

        return 'on-time';
    }

    /**
     * Update attendance with check-out time and recalculate overtime
     */
    public function checkOut(Carbon $checkOutTime): void
    {
        $this->check_out_time = $checkOutTime;
        $this->overtime_hours = (string) number_format($this->calculateOvertimeHours(), 2, '.', '');
        
        // Ensure relationships are loaded for status calculation
        if (!$this->relationLoaded('user')) {
            $this->load(['user.employee', 'attendancePolicy']);
        }
        
        // Automatically recalculate attendance status based on work shift
        $this->attendance_status = $this->determineAttendanceStatus();
        $this->save();
    }

    /**
     * Scope for today's attendance
     */
    public function scopeToday($query)
    {
        return $query->whereDate('attendance_date', today());
    }

    /**
     * Scope for specific user
     */
    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope for date range
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('attendance_date', [$startDate, $endDate]);
    }
}
