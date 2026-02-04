<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\WorkingShift;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class WorkingShiftController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return WorkingShift::query()->get();
        }, 'Working shifts retrieved successfully', 'Failed to retrieve working shifts');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return $this->doDBTransaction(function () {
            return WorkingShift::query()->get();
        }, 'Working shift created successfully', 'Failed to create working shift');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:255',
            'shift_type' => 'nullable|string|max:255',
            'start_time' => 'required|date_format:H:i',
            'end_time'   => 'required|date_format:H:i',
            'notes'      => 'nullable|string|max:1000',
        ]);

        $validator->after(function ($v) use ($request) {
            if (!$request->filled('start_time') || !$request->filled('end_time')) {
                return;
            }
            $start = Carbon::createFromFormat('H:i', $request->start_time);
            $end   = Carbon::createFromFormat('H:i', $request->end_time);
            if ($start->eq($end)) {
                $v->errors()->add('end_time', 'The end time must be different from start time.');
            }
        });

        $validator->validate();

        $startTime = Carbon::createFromFormat('H:i', $request->start_time)->format('H:i:s');
        $endTime   = Carbon::createFromFormat('H:i', $request->end_time)->format('H:i:s');

        return $this->doDBTransaction(function () use ($request, $startTime, $endTime) {
                // Use the provided name if it exists and is not empty, otherwise generate one
            $name = (!empty($request->name) && trim($request->name) !== '')
                ? trim($request->name)
                : ('Shift ' . substr($startTime, 0, 5) . '-' . substr($endTime, 0, 5));

            $workingShift = WorkingShift::create([
                'name'       => $name,
                'shift_type' => $request->shift_type,
                'start_time' => $startTime,
                'end_time'   => $endTime,
                'notes'      => $request->notes,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            return $workingShift;
        }, 'Working shift created successfully', 'Failed to create working shift');
    }

    /**
     * Display the specified resource.
     */
    public function show(WorkingShift $workingShift)
    {
        return $this->doDBTransaction(function () use ($workingShift) {
            return WorkingShift::find($workingShift->id);
        }, 'Working shift retrieved successfully', 'Failed to retrieve working shift');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(WorkingShift $workingShift)
    {
        return $this->doDBTransaction(function () use ($workingShift) {
            return WorkingShift::find($workingShift->id);
        }, 'Working shift retrieved successfully', 'Failed to retrieve working shift');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, WorkingShift $workingShift)
    {
        $validator = Validator::make($request->all(), [
            'start_time' => 'sometimes|required|date_format:H:i',
            'end_time'   => 'sometimes|required|date_format:H:i',
            'notes'      => 'nullable|string|max:1000',
            'name'       => 'nullable|string|max:255|unique:working_shifts,name,' . $workingShift->id,
            'shift_type' => 'nullable|string|max:255',
            'is_active'  => 'nullable|boolean',
        ]);

        $validator->after(function ($v) use ($request) {
            if (!$request->filled('start_time') || !$request->filled('end_time')) {
                return;
            }
            $start = Carbon::createFromFormat('H:i', $request->start_time);
            $end   = Carbon::createFromFormat('H:i', $request->end_time);
            if ($start->eq($end)) {
                $v->errors()->add('end_time', 'The end time must be different from start time.');
            }
        });

        $validator->validate();

        return $this->doDBTransaction(function () use ($request, $workingShift) {
            $payload = [];

            if ($request->filled('start_time')) {
                $payload['start_time'] = Carbon::createFromFormat('H:i', $request->start_time)->format('H:i:s');
            }
            if ($request->filled('end_time')) {
                $payload['end_time'] = Carbon::createFromFormat('H:i', $request->end_time)->format('H:i:s');
            }
            if ($request->exists('notes')) {
                $payload['notes'] = $request->notes;
            }
            if ($request->filled('name')) {
                $payload['name'] = $request->name;
            }
            if ($request->exists('shift_type')) {
                $payload['shift_type'] = $request->shift_type;
            }
            if ($request->exists('is_active')) {
                $payload['is_active'] = (bool) $request->boolean('is_active');
            }
            $payload['updated_by'] = auth()->id();

            $workingShift->update($payload);
            return $workingShift->fresh();
        }, 'Working shift updated successfully', 'Failed to update working shift');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(WorkingShift $workingShift)
    {
        return $this->doDBTransaction(function () use ($workingShift) {
            $workingShift->delete();
            return ['id' => $workingShift->id];
        }, 'Working shift deleted successfully', 'Failed to delete working shift');
    }
}
