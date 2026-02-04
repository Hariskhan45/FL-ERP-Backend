<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\HRM\EmployeeLeave;
use App\Models\HRM\LeaveType;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EmployeeLeaveController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                // $authUser = Auth::user();
                return EmployeeLeave::query()
                    ->with('user', 'leaveType')
                    ->when($request->user_id, function ($q) use ($request) {
                        $q->where('user_id', $request->user_id);
                    })
                    ->with('user.employee', 'leaveType')
                    ->get();
            },
            'Employee Leaves retrieved successfully.',
            'Employee Leaves could not be retrieved.'
        );
    }

    /**
     * Provide options for employee leave forms (e.g., leave types).
     */
    public function options()
    {
        return $this->doDBTransaction(
            function () {
                return [
                    'leave_types' => LeaveType::query()->get(),
                ];
            },
            'Employee leave options retrieved successfully.',
            'Employee leave options could not be retrieved.'
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return $this->doDBTransaction(function () {
            return EmployeeLeave::query()->with('user', 'leaveType')->get();
        }, 'Employee leaves retrieved successfully', 'Failed to retrieve employee leaves');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'leave_type_id' => 'required|exists:leave_types,id',
            'from_date' => 'required',
            'to_date' => 'required',
            'reason' => 'required',
            'status' => 'nullable|in:pending,approved,rejected',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $totalDays = Carbon::parse($request->from_date)->diffInDays(Carbon::parse($request->to_date)) + 1;
                return EmployeeLeave::query()->create([
                    'user_id' => $request->user_id,
                    'leave_type_id' => $request->leave_type_id,
                    'start_date' => $request->from_date,
                    'end_date' => $request->to_date,
                    'total_days' => $totalDays,
                    'reason' => $request->reason,
                    'status' => 'pending',
                ]);
            },
            'Employee Leave created successfully.',
            'Employee Leave could not be created.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(EmployeeLeaveController $employeeLeaveController)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(EmployeeLeaveController $employeeLeaveController)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, EmployeeLeaveController $employeeLeaveController)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(EmployeeLeaveController $employeeLeaveController)
    {
        //
    }

    public function updateEmployeeLeaveStatus(Request $request, EmployeeLeave $employeeLeave)
    {
        $request->validate([
            'status' => 'required|in:pending,approved,in-review,rejected',
            'remarks' => 'required|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $employeeLeave) {

                // Prevent updates if the loan is already approved or rejected
                if (in_array($employeeLeave->status, ['approved', 'rejected'])) {
                    throw new \Exception('You cannot change the status of an approved or rejected leave.');
                }

                $employeeLeave->status = $request->status;
                $employeeLeave->remarks = $request->remarks;
                $employeeLeave->approved_by = $request->status==='approved' ? auth()->id() : null;
                $employeeLeave->rejected_by = $request->status==='rejected' ? auth()->id() : null;
                $employeeLeave->save();
                return $employeeLeave;
            },
            'Employee Leave status updated successfully.',
            'Employee Leave status could not be updated.'
        );
    }
}
