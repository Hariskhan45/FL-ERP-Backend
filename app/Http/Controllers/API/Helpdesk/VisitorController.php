<?php

namespace App\Http\Controllers\API\Helpdesk;

use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\StatusTracking;
use App\Models\Helpdesk\Visitor;
use Illuminate\Http\Request;

class VisitorController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return Visitor::all();
            },
            'Visitors retrieved successfully.',
            'Failed to retrieve visitors, Please try again.'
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
            'phone_number' => 'required|string',
            'email' => 'nullable|email',
            'company' => 'nullable|string',
            'reason_for_visit' => 'required|string',
            'message' => 'required|string',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $visitor = new Visitor();
                $visitor->name = $request->name;
                $visitor->phone_number = $request->phone_number;
                $visitor->email = $request->email;
                $visitor->company = $request->company;
                $visitor->reason_for_visit = $request->reason_for_visit;
                $visitor->message = $request->message;
                $visitor->assigned_to = $request->assigned_to;
                $visitor->save();

                $trackingData = [
                    'source_id' => $visitor->id,
                    'source_type' => Visitor::class,
                ];

                if ($request->assigned_to) {
                    $trackingData['status'] = StatusEnum::Assigned->value;
                    $trackingData['assigned_to'] = $request->assigned_to;
                    $trackingData['assigned_by'] = auth()->id();
                    $trackingData['assigned_at'] = now();
                } else {
                    $trackingData['status'] = StatusEnum::Pending->value;
                }

                StatusTracking::query()->create($trackingData);

                return $visitor;
            },
            'Visitor created successfully.',
            'Failed to create visitor, Please try again.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Visitor $visitor)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Visitor $visitor)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Visitor $visitor)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Visitor $visitor)
    {
        //
    }

    /**
     * Update the status of the specified resource.
     */

    public function updateStatus(Request $request, Visitor $visitor)
    {
        $request->validate([
            'status' => 'required|string|in:' . StatusEnum::class->values()->implode(','),
            'remarks' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $visitor) {
                $visitor->status = $request->status;
                $visitor->save();

                $trackingData = [
                    'source_id' => $visitor->id,
                    'source_type' => Visitor::class,
                    'status' => $request->status,
                    'remarks' => $request->remarks,
                ];

                if($request->status==StatusEnum::Assigned->value) {
                    $trackingData['assigned_to'] = $request->assigned_to;
                    $trackingData['assigned_by'] = auth()->id();
                    $trackingData['assigned_at'] = now();
                }
                StatusTracking::query()->create($trackingData);

                return $visitor;
            },
            'Visitor status updated successfully.',
            'Failed to update visitor status, Please try again.'
        );
    }

    /**
     * Assign the specified resource.
     */

    public function assign(Request $request, Visitor $visitor)
    {
        $request->validate([
            'assigned_to' => 'required|exists:users,id',
            'remarks' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $visitor) {
                $visitor->assigned_to = $request->assigned_to;
                $visitor->save();

                StatusTracking::query()->create([
                    'source_id' => $visitor->id,
                    'source_type' => Visitor::class,
                    'status' => StatusEnum::Assigned->value,
                    'assigned_to' => $request->assigned_to,
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                    'remarks' => $request->remarks,
                ]);

                return $visitor;
            },
            'Visitor assigned successfully.',
            'Failed to assign visitor, Please try again.'
        );
    }
}
