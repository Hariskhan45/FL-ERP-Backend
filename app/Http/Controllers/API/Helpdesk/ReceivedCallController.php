<?php

namespace App\Http\Controllers\API\Helpdesk;

use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\StatusTracking;
use App\Models\Helpdesk\ReceivedCall;
use Illuminate\Http\Request;

class ReceivedCallController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return ReceivedCall::all();
            },
            'Received calls retrieved successfully.',
            'Failed to retrieve received calls, Please try again.'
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
            'reason_for_call' => 'required|string',
            'message' => 'required|string',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $receivedCall = new ReceivedCall();
                $receivedCall->name = $request->name;
                $receivedCall->phone_number = $request->phone_number;
                $receivedCall->email = $request->email;
                $receivedCall->company = $request->company;
                $receivedCall->reason_for_call = $request->reason_for_call;
                $receivedCall->message = $request->message;
                $receivedCall->assigned_to = $request->assigned_to;
                $receivedCall->save();

                $trackingData = [
                    'source_id' => $receivedCall->id,
                    'source_type' => ReceivedCall::class,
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

                return $receivedCall;
            },
            'Received call created successfully.',
            'Failed to create received call, Please try again.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(ReceivedCall $receivedCall)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ReceivedCall $receivedCall)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ReceivedCall $receivedCall)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ReceivedCall $receivedCall)
    {
        //
    }

    /**
     * Update the status of the specified resource.
     */

    public function updateStatus(Request $request, ReceivedCall $receivedCall)
    {
        $request->validate([
            'status' => 'required|string|in:' . StatusEnum::class->values()->implode(','),
            'remarks' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $receivedCall) {
                $receivedCall->status = $request->status;
                $receivedCall->save();

                $trackingData = [
                    'source_id' => $receivedCall->id,
                    'source_type' => ReceivedCall::class,
                    'status' => $request->status,
                    'remarks' => $request->remarks,
                ];

                if ($request->status == StatusEnum::Assigned->value) {
                    $trackingData['assigned_to'] = $request->assigned_to;
                    $trackingData['assigned_by'] = auth()->id();
                    $trackingData['assigned_at'] = now();
                }
                StatusTracking::query()->create($trackingData);

                return $receivedCall;
            },
            'Received call status updated successfully.',
            'Failed to update received call status, Please try again.'
        );
    }

    /**
     * Assign the specified resource.
     */

    public function assign(Request $request, ReceivedCall $receivedCall)
    {
        $request->validate([
            'assigned_to' => 'required|exists:users,id',
            'remarks' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $receivedCall) {
                $receivedCall->assigned_to = $request->assigned_to;
                $receivedCall->save();

                StatusTracking::query()->create([
                    'source_id' => $receivedCall->id,
                    'source_type' => ReceivedCall::class,
                    'status' => StatusEnum::Assigned->value,
                    'remarks' => $request->remarks,
                ]);

                return $receivedCall;
            },
            'Received call assigned successfully.',
            'Failed to assign received call, Please try again.'
        );
    }
}
