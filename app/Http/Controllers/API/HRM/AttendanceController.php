<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\HRM\Employee;
use App\Models\HRM\EmployeeAttendance;
use App\Models\HRM\AttendancePolicy;
use App\Models\HRM\EmployeePolicyAssignment;
use App\Models\HRM\WorkRosterEmployee;
use App\Models\HRM\WorkRoster;
use App\Models\User;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AttendanceController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                $employees = Employee::query()->select('user_id')->get();
                $employeeIds = $employees->pluck('user_id')->toArray();
                $users = User::query()
                    ->select('id', 'name', 'email')
                    ->with(['employee.activePolicyAssignment.attendancePolicy'])
                    ->whereIn('id', $employeeIds)
                    ->get();

                $todayAttendance = EmployeeAttendance::query()->whereDate('attendance_date', now()->toDateString())->get();
                return $users->map(function ($user) use ($todayAttendance) {
                    $user->attendance = $todayAttendance->where('user_id', $user->id)->first();
                    return $user;
                });
            },
            'Employee Attendance fetched successfully',
            'Employee Attendance could not be fetched, Please try again!'
        );
    }

    /**
     * Check if employee has an active attendance policy
     */
    public function checkEmployeePolicy(Request $request, $userId = null)
    {
        try {
            // Handle both GET (URL parameter) and POST (request body) requests
            $userId = $userId ?? $request->input('user_id');
            
            if (!$userId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User ID is required'
                ], 400);
            }
            
            $employee = User::with(['employee.department', 'employee.designation'])->find($userId);
            
            if (!$employee || !$employee->employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], 404);
            }

            $activePolicyAssignment = EmployeePolicyAssignment::withoutGlobalScopes()
                ->where('employee_id', $employee->employee->id)
                ->where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('end_date')
                        ->orWhere('end_date', '>=', now()->toDateString());
                })
                ->where('start_date', '<=', now()->toDateString())
                ->with('attendancePolicy')
                ->first();

            // Fallback: handle legacy/misassigned rows where employee_id was set to user_id
            if (!$activePolicyAssignment) {
                $legacyAssignment = EmployeePolicyAssignment::withoutGlobalScopes()
                    ->where('employee_id', $employee->id) // user's id mistakenly stored as employee_id
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('end_date')
                            ->orWhere('end_date', '>=', now()->toDateString());
                    })
                    ->where('start_date', '<=', now()->toDateString())
                    ->with('attendancePolicy')
                    ->first();

                if ($legacyAssignment) {
                    // Auto-repair: remap to correct employee_id
                    $legacyAssignment->employee_id = $employee->employee->id;
                    $legacyAssignment->save();
                    $activePolicyAssignment = $legacyAssignment;
                }
            }

            if (!$activePolicyAssignment) {
                return response()->json([
                    'success' => false,
                    'message' => 'No active attendance policy assigned to this employee',
                    'has_policy' => false
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Employee has active attendance policy',
                'has_policy' => true,
                'policy' => $activePolicyAssignment->attendancePolicy,
                'assignment' => $activePolicyAssignment,
                'employee' => $employee->employee
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error checking employee policy: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Mark attendance (check-in or check-out)
     */
    public function markAttendance(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'attendance_type' => 'required|in:check_in,check_out,check-in,check-out',
            'notes' => 'nullable|string|max:500',
            'location' => 'nullable|string',
            'photo' => 'nullable|string' // base64 encoded photo
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $employee = User::with('employee')->find($request->user_id);
                
                if (!$employee || !$employee->employee) {
                    throw new \Exception('Employee not found');
                }

                // Check if employee has active policy
                $activePolicyAssignment = EmployeePolicyAssignment::withoutGlobalScopes()
                    ->where('employee_id', $employee->employee->id)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('end_date')
                            ->orWhere('end_date', '>=', now()->toDateString());
                    })
                    ->where('start_date', '<=', now()->toDateString())
                    ->with('attendancePolicy')
                    ->first();

                if (!$activePolicyAssignment) {
                    throw new \Exception('No active attendance policy assigned to this employee');
                }

               $today = now()->toDateString();
                $attendance = EmployeeAttendance::where('user_id', $request->user_id)
                    ->where('attendance_date', $today)
                    ->first();

                // Normalize attendance_type to use underscores for consistency
                $attendanceType = str_replace('-', '_', $request->attendance_type);

                if ($attendanceType === 'check_in') {
                    if ($attendance && $attendance->check_in_time) {
                        throw new \Exception('Employee has already checked in today');
                    }

                    $checkInTime = now();
                    $checkInDate = $checkInTime->toDateString();

                    if (!$attendance) {
                        $attendance = new EmployeeAttendance();
                        $attendance->user_id = $request->user_id;
                        $attendance->attendance_policy_id = $activePolicyAssignment->attendance_policy_id;
                        $attendance->attendance_date = Carbon::parse($checkInDate);
                    } else {
                        // Update attendance_date to match check-in date if they differ
                        $currentAttendanceDate = is_object($attendance->attendance_date)
                            ? $attendance->attendance_date->format('Y-m-d')
                            : Carbon::parse($attendance->attendance_date)->format('Y-m-d');
                        
                        if ($currentAttendanceDate !== $checkInDate) {
                            $attendance->attendance_date = Carbon::parse($checkInDate);
                        }
                    }

                    // Attach roster id for the day if available
                    $workRosterEmployee = WorkRosterEmployee::where('employee_id', $employee->employee->id)
                        ->whereHas('workRoster', function ($query) use ($checkInDate) {
                            $query->where('date', $checkInDate);
                        })
                        ->first();

                    if ($workRosterEmployee) {
                        $attendance->work_roster_id = $workRosterEmployee->work_roster_id;
                    } else {
                        // Fallback: if roster not found, keep null; status calc will still work
                    }

                    $attendance->check_in_time = $checkInTime;
                    $attendance->notes = $request->notes;
                    
                    // Load relationships needed for status calculation
                    $attendance->load(['user.employee', 'attendancePolicy']);
                    
                    // Automatically calculate attendance status based on work shift
                    $attendance->attendance_status = $attendance->determineAttendanceStatus();
                    $attendance->save();

                } else { // check_out
                    if (!$attendance || !$attendance->check_in_time) {
                        throw new \Exception('Employee must check in first before checking out');
                    }

                    if ($attendance->check_out_time) {
                        throw new \Exception('Employee has already checked out today');
                    }

                    // If roster id was not stored at check-in, attempt to attach it now
                    if (!$attendance->work_roster_id) {
                        $dateStr = is_object($attendance->attendance_date)
                            ? method_exists($attendance->attendance_date, 'format')
                                ? $attendance->attendance_date->format('Y-m-d')
                                : (string) $attendance->attendance_date
                            : (string) $attendance->attendance_date;

                        $workRosterEmployee = WorkRosterEmployee::where('employee_id', $employee->employee->id)
                            ->whereHas('workRoster', function ($query) use ($dateStr) {
                                $query->where('date', $dateStr);
                            })
                            ->first();

                        if ($workRosterEmployee) {
                            $attendance->work_roster_id = $workRosterEmployee->work_roster_id;
                            $attendance->save();
                        }
                    }

                    // Load relationships needed for status calculation
                    $attendance->load(['user.employee', 'attendancePolicy']);
                    
                    $checkOutTime = now();
                    $attendance->checkOut($checkOutTime);
                    if ($request->notes) {
                        $attendance->notes = ($attendance->notes ? $attendance->notes . ' | ' : '') . $request->notes;
                        $attendance->save();
                    }
                }

                return $attendance->load(['user.employee', 'attendancePolicy']);
            },
            'Attendance marked successfully',
            'Failed to mark attendance'
        );
    }

    /**
     * Get attendance statistics
     */
    public function getAttendanceStats(Request $request)
    {
        $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'department_id' => 'nullable|exists:departments,id'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $startDate = $request->start_date ?? now()->startOfMonth()->toDateString();
                $endDate = $request->end_date ?? now()->endOfMonth()->toDateString();

                $query = EmployeeAttendance::with(['user.employee', 'attendancePolicy'])
                    ->whereBetween('attendance_date', [$startDate, $endDate]);

                if ($request->user_id) {
                    $query->where('user_id', $request->user_id);
                }

                if ($request->department_id) {
                    $query->whereHas('user.employee', function ($q) use ($request) {
                        $q->where('department_id', $request->department_id);
                    });
                }

                $attendances = $query->get();

                $stats = [
                    'total_records' => $attendances->count(),
                    'on_time' => $attendances->where('attendance_status', 'on-time')->count(),
                    'late' => $attendances->where('attendance_status', 'late')->count(),
                    'early' => $attendances->where('attendance_status', 'early')->count(),
                    'total_overtime_hours' => $attendances->sum('overtime_hours'),
                    'average_overtime_hours' => $attendances->avg('overtime_hours'),
                    'employees_with_attendance' => $attendances->unique('user_id')->count(),
                ];

                return [
                    'stats' => $stats,
                    'period' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate
                    ]
                ];
            },
            'Attendance statistics fetched successfully',
            'Failed to fetch attendance statistics'
        );
    }

    /**
     * Get employee attendance history
     */
    public function getEmployeeAttendanceHistory(Request $request, $userId = null)
    {
        // Handle both GET (query parameters) and POST (request body) requests
        $userId = $userId ?? $request->input('user_id') ?? auth()->id();
        
        $request->validate([
            'user_id' => 'nullable|exists:users,id',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'per_page' => 'nullable|integer|min:1|max:100'
        ]);

        try {
            $employee = User::with('employee')->find($userId);
            
            if (!$employee || !$employee->employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], 404);
            }

            $startDate = $request->start_date ?? now()->startOfMonth()->toDateString();
            $endDate = $request->end_date ?? now()->endOfMonth()->toDateString();
            $perPage = $request->per_page ?? 15;

            $attendances = EmployeeAttendance::with(['attendancePolicy'])
                ->where('user_id', $userId)
                ->whereBetween('attendance_date', [$startDate, $endDate])
                ->orderBy('attendance_date', 'desc')
                ->paginate($perPage);

            return response()->json([
                'success' => true,
                'message' => 'Employee attendance history fetched successfully',
                'data' => $attendances,
                'employee' => $employee
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch attendance history: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'in_time' => 'nullable',
            'out_time' => 'nullable',
            'remarks' => 'nullable',
            'attendance_type' => 'required|in:check_in,check_out',
            'status' => 'nullable|in:present,absent,half_day,late,early',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $attendance = EmployeeAttendance::query()->where('user_id', $request->user_id)->whereDate('created_at', now()->toDateString())->first();

                if ($attendance) {
                    if ($request->attendance_type === 'check_in') {
                        $attendance->in_time = now()->toTimeString();
                    } else {
                        $attendance->out_time = now()->toTimeString();
                    }
                    $attendance->save();
                } else {
                    $attendance = EmployeeAttendance::create([
                        'user_id' => $request->user_id,
                        'in_time' => $request->attendance_type === 'check_in' ? now()->toTimeString() : null,
                        'out_time' => $request->attendance_type === 'check_out' ? now()->toTimeString() : null,
                        'attendance_date' => now()->toDateString(),
                        'status' => $request->status ?? 'present',
                        'remarks' => $request->remarks,
                    ]);
                }

                return $attendance;
            },
            'Employee Attendance created successfully',
            'Employee Attendance could not be created, Please try again!'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        //        return $this->doDBTransaction(
        //            function () use ($user) {
        //                $attendance = EmployeeAttendance::query()->where('user_id', $user->id)->whereDate('created_at', now()->toDateString())->first();
        //                return $attendance;
        //            },
        //            'Employee Attendance fetched successfully',
        //            'Employee Attendance could not be fetched, Please try again!'
        //        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(EmployeeAttendance $employeeAttendance)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, EmployeeAttendance $employeeAttendance)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(EmployeeAttendance $employeeAttendance)
    {
        //
    }

    public function getEmployeesForAttendance()
    {
        return $this->doDBTransaction(
            function () {
                $employees = Employee::query()->select('user_id')->get();
                $employeeIds = $employees->pluck('user_id')->toArray();
                $users = User::query()
                    ->with([
                        'employee',
                        'currentAttendance',
                        'employee.activePolicyAssignment.attendancePolicy',
                    ])
                    ->whereIn('id', $employeeIds)
                    ->get();

                $users = $users->map(function ($user) {
                    if ($user->employee && !$user->employee->activePolicyAssignment) {
                        $legacyAssignment = EmployeePolicyAssignment::withoutGlobalScopes()
                            ->where('employee_id', $user->id)
                            ->active()
                            ->with('attendancePolicy')
                            ->first();
                        if ($legacyAssignment) {
                            $legacyAssignment->employee_id = $user->employee->id;
                            $legacyAssignment->save();
                            $user->employee->setRelation('activePolicyAssignment', $legacyAssignment);
                        }
                    }
                    return $user;
                });
                return $users;
            },
            'Employees fetched successfully',
            'Employees could not be fetched, Please try again!'
        );
    }

    public function updateAttendance(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'in_time' => 'nullable',
            'out_time' => 'nullable',
            'attendance_type' => 'required|in:check_in,check_out',
            // 'status' => 'nullable|in:present,absent,half_day,late,early',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $attendance = EmployeeAttendance::query()->where('user_id', $request->user_id)->whereDate('created_at', now()->toDateString())->first();

                if ($attendance) {
                    if ($request->attendance_type === 'check_in') {
                        $attendance->in_time = now()->toTimeString();
                    } else {
                        $attendance->out_time = now()->toTimeString();
                    }
                    $attendance->save();
                } else {
                    $attendance = EmployeeAttendance::create([
                        'user_id' => $request->user_id,
                        'in_time' => $request->attendance_type === 'check_in' ? now()->toTimeString() : null,
                        'out_time' => $request->attendance_type === 'check_out' ? now()->toTimeString() : null,
                        'attendance_date' => now()->toDateString(),
                        'status' => $request->status ?? 'present',
                        'remarks' => $request->remarks,
                    ]);
                }

                return $attendance;
            },
            'Employee Attendance created successfully',
            'Employee Attendance could not be created, Please try again!'
        );
    }

    public function getEmployeeAttendance(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $employee = User::query()->with('employee')->find($request->user_id);
                return EmployeeAttendance::query()
                    ->where('user_id', $request->user_id)
                    ->when($request->attendanceMonthYear, function ($query) use ($request) {
                        $query->whereMonth('created_at', $request->attendanceMonthYear['month'])
                            ->whereYear('created_at', $request->attendanceMonthYear['year']);
                    })
                    ->get();
            },
            'Employee Attendance fetched successfully',
            'Employee Attendance could not be fetched, Please try again!'
        );
    }

    /**
     * Verify an employee's shift window and expected status for a given date.
     * Supports POST (body: user_id, date, check_in_time?, check_out_time?)
     * and GET (params: userId, date?).
     */
    public function verifyShiftWindow(Request $request, $userId = null)
    {
        try {
            $userId = $userId ?? $request->input('user_id');
            $date = $request->input('date') ?? now()->toDateString();
            $checkInTime = $request->input('check_in_time');
            $checkOutTime = $request->input('check_out_time');

            if (!$userId) {
                return response()->json([
                    'success' => false,
                    'message' => 'User ID is required'
                ], 400);
            }

            $user = User::with('employee')->find($userId);
            if (!$user || !$user->employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], 404);
            }

            // Find roster assignment for the date
            $workRosterEmployee = WorkRosterEmployee::where('employee_id', $user->employee->id)
                ->whereHas('workRoster', function ($query) use ($date) {
                    $query->where('date', $date);
                })
                ->with(['workRoster.workingShift', 'workingShift'])
                ->first();

            $roster = $workRosterEmployee ? $workRosterEmployee->workRoster : null;
            $shift = null;
            if ($workRosterEmployee) {
                $shift = $workRosterEmployee->workingShift ?: ($roster ? $roster->workingShift : null);
            }

            // Expected times
            $expectedStart = null;
            $expectedEnd = null;
            if ($shift && $shift->start_time) {
                $expectedStart = Carbon::parse($date . ' ' . $shift->start_time);
            } else {
                $expectedStart = Carbon::parse($date . ' 09:00:00');
            }
            if ($shift && $shift->end_time) {
                $expectedEnd = Carbon::parse($date . ' ' . $shift->end_time);
            } else {
                // Derive from policy when end_time not specified
                $policyAssignment = EmployeePolicyAssignment::withoutGlobalScopes()
                    ->where('employee_id', $user->employee->id)
                    ->where('status', 'active')
                    ->where(function ($q) {
                        $q->whereNull('end_date')
                            ->orWhere('end_date', '>=', now()->toDateString());
                    })
                    ->where('start_date', '<=', now()->toDateString())
                    ->with('attendancePolicy')
                    ->first();
                if ($policyAssignment && $policyAssignment->attendancePolicy) {
                    $workDayHours = (float) $policyAssignment->attendancePolicy->working_hours_per_day;
                    $wholeHours = (int) floor($workDayHours);
                    $remainingMinutes = (int) round(($workDayHours - $wholeHours) * 60);
                    $expectedEnd = (clone $expectedStart)->addHours($wholeHours)->addMinutes($remainingMinutes);
                } else {
                    $expectedEnd = (clone $expectedStart)->addHours(9);
                }
            }

            // Optional status evaluation using policy tolerances
            $attendanceStatus = null;
            $policyAssignment = EmployeePolicyAssignment::withoutGlobalScopes()
                ->where('employee_id', $user->employee->id)
                ->where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('end_date')
                        ->orWhere('end_date', '>=', now()->toDateString());
                })
                ->where('start_date', '<=', now()->toDateString())
                ->with('attendancePolicy')
                ->first();
            $policy = $policyAssignment ? $policyAssignment->attendancePolicy : null;
            // $maxLateMinutes = (float) ($policy->max_late_arrival_hours ?? 0) * 60;
            // $maxEarlyMinutes = (float) ($policy->max_early_departure_hours ?? 0) * 60;
             $maxLateHours = (float) ($policy->max_late_arrival_hours ?? 0);
             $maxEarlyHours = (float) ($policy->max_early_departure_hours ?? 0);
            if ($checkInTime) {
                $checkIn = Carbon::parse($checkInTime);
                $diffHours = $checkIn->diffInHours($expectedStart, false); // positive => late
                $attendanceStatus = ($diffHours > 0 && $diffHours > $maxLateHours) ? 'late' : 'on-time';
            }
            if ($checkOutTime) {
                $checkOut = Carbon::parse($checkOutTime);
                 $diffHours = $checkOut->diffInHours($expectedEnd, false); // negative => early
                if ($diffHours < -$maxEarlyHours) {
                    $attendanceStatus = 'early';
                } else {
                    $attendanceStatus = $attendanceStatus ?: 'on-time';
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'Shift verification fetched successfully',
                'data' => [
                    'date' => $date,
                    'work_roster_id' => $roster ? $roster->id : null,
                    'working_shift_id' => $shift ? $shift->id : null,
                    'expected_start_time' => $expectedStart->toDateTimeString(),
                    'expected_end_time' => $expectedEnd->toDateTimeString(),
                    'attendance_status' => $attendanceStatus,
                    'policy' => $policy,
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to verify shift: ' . $e->getMessage()
            ], 500);
        }
    }
}
