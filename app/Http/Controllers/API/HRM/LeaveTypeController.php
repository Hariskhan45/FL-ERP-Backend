<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\HRM\LeaveType;
use Illuminate\Http\Request;

class LeaveTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return LeaveType::query()->get();
            },
            'Leave types retrieved successfully',
            'Leave types could not be retrieved'
        );
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'description' => 'required|string',
            'min_leave_count' => 'required|numeric',
            'max_leave_count' => 'required|numeric',
            'carry_forward_limit' => 'required|numeric',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $leaveType = new LeaveType();
                $leaveType->code = uniqid('LT', true);
                $leaveType->name = $request->name;
                $leaveType->description = $request->description;
                $leaveType->min_leave_count = $request->min_leave_count;
                $leaveType->max_leave_count = $request->max_leave_count;
                $leaveType->carry_forward_limit = $request->carry_forward_limit;
                $leaveType->save();

                return $leaveType;
            },
            'Leave type created successfully',
            'Leave type could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(LeaveType $leaveType)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(LeaveType $leaveType)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, LeaveType $leaveType)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(LeaveType $leaveType)
    {
        //
    }
}
