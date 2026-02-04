<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\AttendancePolicy;
use App\Models\HRM\EmployeePolicyAssignment;
use Illuminate\Http\Request;

class AttendancePolicyController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return AttendancePolicy::with([
                    'employeeAssignments.employee'
                ])
                ->withCount([
                    'employeeAssignments',
                    'activeAssignments'
                ])->get();
            },
            'Attendance Policies fetched successfully',
            'Attendance Policies could not be fetched, Please try again!'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|string',
            'work_hours_per_day' => 'nullable|numeric|min:0|max:24',
            'work_days_per_week' => 'nullable|integer|min:1|max:7',
            'week_starts_on' => 'nullable|string',
            'max_late_arrival_hours' => 'nullable|numeric|min:0',
            'max_early_departure_hours' => 'nullable|numeric|min:0',
            'late_arrival_deduction_hours' => 'nullable|numeric|min:0',
            'regular_overtime_rate' => 'nullable|numeric|min:0',
            'weekend_overtime_rate' => 'nullable|numeric|min:0',
            'holiday_overtime_rate' => 'nullable|numeric|min:0',
            'min_overtime_hours' => 'nullable|numeric|min:0',
            'max_daily_overtime' => 'nullable|numeric|min:0',
            'max_weekly_overtime' => 'nullable|numeric|min:0',
            'mandatory_break_after_hours' => 'nullable|numeric|min:0',
            'default_break_duration_hours' => 'nullable|numeric|min:0',
            'unpaid_break_duration_hours' => 'nullable|numeric|min:0',
            'require_location_check' => 'nullable|boolean',
            'allow_remote_work' => 'nullable|boolean',
            'require_photo_verification' => 'nullable|boolean',
            'annual_leave' => 'nullable|numeric|min:0',
            'sick_leave' => 'nullable|numeric|min:0',
            'max_consecutive_leave' => 'nullable|numeric|min:0',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $data = [
                    'policy_name' => $request->name,
                    'description' => $request->description,
                    'is_active' => $request->status === 'Active' ? true : false,
                    'working_hours_per_day' => $request->work_hours_per_day ?? 8,
                    'working_days_per_week' => $request->work_days_per_week ?? 5,
                    'week_starts_on' => $request->week_starts_on ?? 'Monday',
                    'max_late_arrival_hours' => $request->max_late_arrival_hours ?? 0.25,
                    'max_early_departure_hours' => $request->max_early_departure_hours ?? 0.25,
                    'late_arrival_deduction_hours' => $request->late_arrival_deduction_hours ?? 0,
                    'regular_overtime_rate' => $request->regular_overtime_rate ?? 1.5,
                    'weekend_overtime_rate' => $request->weekend_overtime_rate ?? 2.0,
                    'holiday_overtime_rate' => $request->holiday_overtime_rate ?? 2.5,
                    'min_overtime_hours' => $request->min_overtime_hours ?? 0.5,
                    'max_daily_overtime' => $request->max_daily_overtime ?? 4.0,
                    'max_weekly_overtime' => $request->max_weekly_overtime ?? 12.0,
                    'mandatory_break_after_hours' => $request->mandatory_break_after_hours ?? 6.0,
                    'default_break_duration_hours' => $request->default_break_duration_hours ?? 1.0,
                    'unpaid_break_duration_hours' => $request->unpaid_break_duration_hours ?? 0.5,
                    'require_location_check' => $request->require_location_check ?? false,
                    'allow_remote_work' => $request->allow_remote_work ?? false,
                    'require_photo_verification' => $request->require_photo_verification ?? false,
                    'annual_leave_days' => $request->annual_leave ?? 21,
                    'sick_leave_days' => $request->sick_leave ?? 10,
                    'max_consecutive_leave_days' => $request->max_consecutive_leave ?? 30,
                ];

                return AttendancePolicy::create($data);
            },
            'Attendance Policy created successfully',
            'Attendance Policy could not be created, Please try again!'
        );
    }

   /**
     * Display the specified resource.
     */
    public function show(AttendancePolicy $attendancePolicy)
    {
        return $this->doDBTransaction(
            function () use ($attendancePolicy) {
                $attendancePolicy->load([
                    'employeeAssignments.employee.user'
                ]);
                $attendancePolicy->loadCount([
                    'employeeAssignments',
                    'activeAssignments'
                ]);
                return $attendancePolicy;
            },
            'Attendance Policy fetched successfully',
            'Attendance Policy could not be fetched, Please try again!'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(AttendancePolicy $attendancePolicy)
    {
        return $this->doDBTransaction(
            function () use ($attendancePolicy) {
                return $attendancePolicy;
            },
            'Attendance Policy fetched successfully',
            'Attendance Policy could not be fetched, Please try again!'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, AttendancePolicy $attendancePolicy)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'nullable|string',
            'work_hours_per_day' => 'nullable|numeric|min:0|max:24',
            'work_days_per_week' => 'nullable|integer|min:1|max:7',
            'week_starts_on' => 'nullable|string',
            'max_late_arrival_hours' => 'nullable|numeric|min:0',
            'max_early_departure_hours' => 'nullable|numeric|min:0',
            'late_arrival_deduction_hours' => 'nullable|numeric|min:0',
            'regular_overtime_rate' => 'nullable|numeric|min:0',
            'weekend_overtime_rate' => 'nullable|numeric|min:0',
            'holiday_overtime_rate' => 'nullable|numeric|min:0',
            'min_overtime_hours' => 'nullable|numeric|min:0',
            'max_daily_overtime' => 'nullable|numeric|min:0',
            'max_weekly_overtime' => 'nullable|numeric|min:0',
            'mandatory_break_after_hours' => 'nullable|numeric|min:0',
            'default_break_duration_hours' => 'nullable|numeric|min:0',
            'unpaid_break_duration_hours' => 'nullable|numeric|min:0',
            'require_location_check' => 'nullable|boolean',
            'allow_remote_work' => 'nullable|boolean',
            'require_photo_verification' => 'nullable|boolean',
            'annual_leave' => 'nullable|numeric|min:0',
            'sick_leave' => 'nullable|numeric|min:0',
            'max_consecutive_leave' => 'nullable|numeric|min:0',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $attendancePolicy) {
                $data = [
                    'policy_name' => $request->name,
                    'description' => $request->description,
                    'is_active' => $request->status === 'Active' ? true : false,
                    'working_hours_per_day' => $request->work_hours_per_day,
                    'working_days_per_week' => $request->work_days_per_week,
                    'week_starts_on' => $request->week_starts_on,
                    'max_late_arrival_hours' => $request->max_late_arrival_hours,
                    'max_early_departure_hours' => $request->max_early_departure_hours,
                    'late_arrival_deduction_hours' => $request->late_arrival_deduction_hours,
                    'regular_overtime_rate' => $request->regular_overtime_rate,
                    'weekend_overtime_rate' => $request->weekend_overtime_rate,
                    'holiday_overtime_rate' => $request->holiday_overtime_rate,
                    'min_overtime_hours' => $request->min_overtime_hours,
                    'max_daily_overtime' => $request->max_daily_overtime,
                    'max_weekly_overtime' => $request->max_weekly_overtime,
                    'mandatory_break_after_hours' => $request->mandatory_break_after_hours,
                    'default_break_duration_hours' => $request->default_break_duration_hours,
                    'unpaid_break_duration_hours' => $request->unpaid_break_duration_hours,
                    'require_location_check' => $request->require_location_check,
                    'allow_remote_work' => $request->allow_remote_work,
                    'require_photo_verification' => $request->require_photo_verification,
                    'annual_leave_days' => $request->annual_leave,
                    'sick_leave_days' => $request->sick_leave,
                    'max_consecutive_leave_days' => $request->max_consecutive_leave,
                ];

                $attendancePolicy->update($data);
                return $attendancePolicy;
            },
            'Attendance Policy updated successfully',
            'Attendance Policy could not be updated, Please try again!'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AttendancePolicy $attendancePolicy)
    {
        return $this->doDBTransaction(
            function () use ($attendancePolicy) {
                $attendancePolicy->delete();
                return $attendancePolicy;
            },
            'Attendance Policy deleted successfully',
            'Attendance Policy could not be deleted, Please try again!'
        );
    }

    /**
     * Toggle the status of the attendance policy.
     */
    public function toggleStatus(AttendancePolicy $attendancePolicy)
    {
        return $this->doDBTransaction(
            function () use ($attendancePolicy) {
                $attendancePolicy->is_active = !$attendancePolicy->is_active;
                $attendancePolicy->save();
                return $attendancePolicy;
            },
            'Attendance Policy status updated successfully',
            'Attendance Policy status could not be updated, Please try again!'
        );
    }

    /**
     * Assign attendance policy to multiple employees.
     */
    public function assignEmployees(Request $request, AttendancePolicy $attendancePolicy)
    {
        $request->validate([
            'employee_ids' => 'required|array|min:1',
            'employee_ids.*' => 'required|integer',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'notes' => 'nullable|string',
        ]);

        // Accept either employee IDs or user IDs; normalize to employee IDs
        $incomingIds = collect($request->employee_ids)->filter()->unique()->values();
        if ($incomingIds->isEmpty()) {
            return response()->json([
                'message' => 'No employees provided',
                'errors' => ['employee_ids' => ['No employees provided']],
            ], 422);
        }

        $employeeIds = \App\Models\HRM\Employee::whereIn('id', $incomingIds)->pluck('id')->toBase();
        $remaining = $incomingIds->diff($employeeIds);
        if ($remaining->isNotEmpty()) {
            $mappedFromUsers = \App\Models\HRM\Employee::whereIn('user_id', $remaining)->pluck('id', 'user_id');
            $employeeIds = $employeeIds->concat($mappedFromUsers->values());
            $unmatched = $remaining->diff($mappedFromUsers->keys());
            if ($unmatched->isNotEmpty()) {
                return response()->json([
                    'message' => 'Some provided IDs are not valid employee or user IDs',
                    'errors' => [
                        'employee_ids' => $unmatched->map(fn ($id) => "ID $id does not match any employee/user")->values(),
                    ],
                ], 422);
            }
        }

        // Replace request employee_ids with normalized employee IDs
        $request->merge(['employee_ids' => $employeeIds->unique()->values()->all()]);

        return $this->doDBTransaction(
            function () use ($request, $attendancePolicy) {
                $assignments = [];
                $assignedCount = 0;
                $skippedCount = 0;

                foreach ($request->employee_ids as $employeeId) {
                    // Check if employee already has an active assignment for this policy
                    $existingAssignment = EmployeePolicyAssignment::where('employee_id', $employeeId)
                        ->where('attendance_policy_id', $attendancePolicy->id)
                        ->where('status', 'active')
                        ->where(function ($q) use ($request) {
                            $q->where(function ($query) use ($request) {
                                $query->where('start_date', '<=', $request->start_date)
                                    ->where(function ($q) use ($request) {
                                        $q->whereNull('end_date')
                                            ->orWhere('end_date', '>=', $request->start_date);
                                    });
                            })->orWhere(function ($query) use ($request) {
                                if ($request->end_date) {
                                    $query->where('start_date', '<=', $request->end_date)
                                        ->where(function ($q) use ($request) {
                                            $q->whereNull('end_date')
                                                ->orWhere('end_date', '>=', $request->end_date);
                                        });
                                }
                            });
                        })
                        ->first();

                    if ($existingAssignment) {
                        $skippedCount++;
                        continue;
                    }

                    // NEW: Check if employee already has any active assignment with a different policy
                    $otherActiveAssignment = EmployeePolicyAssignment::where('employee_id', $employeeId)
                        ->where('attendance_policy_id', '!=', $attendancePolicy->id)
                        ->active()
                        ->first();

                    if ($otherActiveAssignment) {
                        $skippedCount++;
                        continue;
                    }

                    $assignment = EmployeePolicyAssignment::create([
                        'employee_id' => $employeeId,
                        'attendance_policy_id' => $attendancePolicy->id,
                        'start_date' => $request->start_date,
                        'end_date' => $request->end_date,
                        'notes' => $request->notes,
                        'status' => 'active',
                    ]);

                    $assignments[] = $assignment;
                    $assignedCount++;
                }

                return [
                    'assignments' => $assignments,
                    'assigned_count' => $assignedCount,
                    'skipped_count' => $skippedCount,
                    'total_requested' => count($request->employee_ids),
                ];
            },
            'Policy assigned to employees successfully',
            'Policy could not be assigned to employees, Please try again!'
        );
    }
}
