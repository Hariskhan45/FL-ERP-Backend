<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\WorkRoster;
use App\Models\HRM\WorkRosterEmployee;
use App\Models\HRM\WorkingShift;
use App\Models\HRM\Employee;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
class WorkRosterController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                $rosters = WorkRoster::with([
                    'workingShift:id,name,shift_type,start_time,end_time',
                    'rosterEmployees.employee.designation:id,name',
                    'rosterEmployees.employee.department:id,name',
                    'rosterEmployees.employee.user:id,name,email'
                ])->get();

                // Flatten to one record per roster-employee assignment for frontend list
                $items = [];
                foreach ($rosters as $roster) {
                    if ($roster->rosterEmployees && $roster->rosterEmployees->count() > 0) {
                        foreach ($roster->rosterEmployees as $rosterEmployee) {
                            $employee = $rosterEmployee->employee;
                            $item = [
                                'id' => $rosterEmployee->id, // Use roster_employee ID for uniqueness
                                'work_roster_id' => $roster->id, // Keep original roster ID reference
                                'date' => $roster->date,
                                'name' => $roster->name,
                                'start_time' => $roster->start_time,
                                'end_time' => $roster->end_time,
                                'notes' => $roster->notes,
                                'working_shift_id' => $roster->working_shift_id,
                                'company_id' => $roster->company_id,
                                'branch_id' => $roster->branch_id,
                                'created_by' => $roster->created_by,
                                'updated_by' => $roster->updated_by,
                                'created_at' => $roster->created_at,
                                'updated_at' => $roster->updated_at,
                                'working_shift' => $roster->workingShift ? [
                                    'id' => $roster->workingShift->id,
                                    'name' => $roster->workingShift->name,
                                    'shift_type' => $roster->workingShift->shift_type,
                                    'start_time' => $roster->workingShift->start_time,
                                    'end_time' => $roster->workingShift->end_time,
                                ] : null,
                            ];

                            if ($employee) {
                                $item['employee'] = [
                                    'id' => $employee->id,
                                    'employee_code' => $employee->employee_code,
                                    'name' => $employee->name,
                                    'user_id' => $employee->user_id,
                                    'department_id' => $employee->department_id,
                                    'designation_id' => $employee->designation_id,
                                ];

                                if ($employee->designation) {
                                    $item['employee']['designation'] = [
                                        'id' => $employee->designation->id,
                                        'name' => $employee->designation->name,
                                    ];
                                }
                                if ($employee->department) {
                                    $item['employee']['department'] = [
                                        'id' => $employee->department->id,
                                        'name' => $employee->department->name,
                                    ];
                                }
                                if ($employee->user) {
                                    $item['employee']['user'] = [
                                        'id' => $employee->user->id,
                                        'name' => $employee->user->name,
                                        'email' => $employee->user->email,
                                    ];
                                }
                            }

                            $items[] = $item;
                        }
                    } else {
                        // No assigned employees, still include roster row
                        $items[] = [
                            'id' => 'roster_' . $roster->id, // Use unique prefix for rosters without employees
                            'work_roster_id' => $roster->id, // Keep original roster ID reference
                            'date' => $roster->date,
                            'name' => $roster->name,
                            'start_time' => $roster->start_time,
                            'end_time' => $roster->end_time,
                            'notes' => $roster->notes,
                            'working_shift_id' => $roster->working_shift_id,
                            'company_id' => $roster->company_id,
                            'branch_id' => $roster->branch_id,
                            'created_by' => $roster->created_by,
                            'updated_by' => $roster->updated_by,
                            'created_at' => $roster->created_at,
                            'updated_at' => $roster->updated_at,
                            'working_shift' => $roster->workingShift ? [
                                'id' => $roster->workingShift->id,
                                'name' => $roster->workingShift->name,
                                'shift_type' => $roster->workingShift->shift_type,
                                'start_time' => $roster->workingShift->start_time,
                                'end_time' => $roster->workingShift->end_time,
                            ] : null,
                        ];
                    }
                }

                return $items;
            },
            'Rosters fetched successfully',
            'Rosters could not be fetched'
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
        $validator = Validator::make($request->all(), [
            'shift_type' => 'nullable|string',
            'working_shift_id' => 'nullable|exists:working_shifts,id',
            'start_time' => 'required|date_format:H:i',
            'end_time'   => 'required|date_format:H:i',
            'break_duration' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:1000',
            'employee_id' => 'nullable',
            'shift_date' => 'nullable|date',
            'is_recurring' => 'nullable|boolean',
        ]);

        $validator->after(function ($v) use ($request) {
            // Only run if both times are provided (they are required unless alternative shift handling is used)
            if (!$request->filled('start_time') || !$request->filled('end_time')) {
                return;
            }
            $start = Carbon::createFromFormat('H:i', $request->start_time);
            $end   = Carbon::createFromFormat('H:i', $request->end_time);

            // Reject if times are identical
            if ($start->eq($end)) {
                $v->errors()->add('end_time', 'The end time must be different from start time.');
            }
        });

        $validator->validate();

        $startTime = Carbon::createFromFormat('H:i', $request->start_time)->format('H:i:s');
        $endTime   = Carbon::createFromFormat('H:i', $request->end_time)->format('H:i:s');

        return $this->doDBTransaction(
            function () use ($request, $startTime, $endTime) {
                $workingShift = null;
                if ($request->filled('working_shift_id')) {
                    $workingShift = WorkingShift::find($request->working_shift_id);
                } else {
                    $query = WorkingShift::query();
                    if ($request->filled('shift_type')) {
                        $query->whereRaw('LOWER(name) = ?', [strtolower($request->shift_type)]);
                    }
                    $workingShift = $query->first();

                    // If shift not found, create new one from provided timings
                    if (!$workingShift) {
                        $workingShift = WorkingShift::create([
                            'name' => $request->shift_type ? ucfirst($request->shift_type) : 'Custom Shift',
                            'shift_type' => $request->shift_type,
                            'start_time' => $request->start_time,
                            'end_time' => $request->end_time,
                            'notes' => $request->notes,
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);
                    }
                }

                // Update existing shift details if the record already existed
                if ($workingShift->wasRecentlyCreated === false) {
                    $workingShift->start_time = $request->start_time;
                    $workingShift->end_time = $request->end_time;
                    if ($request->exists('notes')) {
                        $workingShift->notes = $request->notes;
                    }
                    if ($request->filled('shift_type')) {
                        $workingShift->name = ucfirst($request->shift_type);
                    }
                    $workingShift->updated_by = auth()->id();
                    $workingShift->save();
                }

                $result = [
                    'working_shift' => $workingShift->fresh(),
                    'roster' => null,
                    'roster_employee' => null,
                    'employee' => null,
                ];

                // If an employee and shift date are provided, maintain backward compatibility
                if ($request->filled('employee_id') && $request->filled('shift_date')) {
                    $employee = Employee::query()
                        ->where('id', $request->employee_id)
                        ->orWhere('user_id', $request->employee_id)
                        ->first();

                    if (!$employee) {
                        throw new HttpResponseException(response()->json([
                            'success' => false,
                            'message' => 'Employee not found',
                            'errors' => [
                                'employee_id' => ['The selected employee id is invalid.']
                            ]
                        ], 422));
                    }

                    // Ensure roster exists for given date and shift
                    $workRoster = WorkRoster::firstOrCreate(
                        [
                            'date' => $request->shift_date,
                            'working_shift_id' => $workingShift->id,
                        ],
                        [
                            'name' => ($request->shift_type ? ucfirst($request->shift_type) : $workingShift->name) . ' Roster',
                            'start_time' => $request->start_time,
                            'end_time' => $request->end_time,
                            'notes' => $request->notes,
                            'is_recurring' => (bool) ($request->is_recurring ?? false),
                        ]
                    );

                    // If roster existed already, update its recurrence flag if provided
                    if ($request->has('is_recurring')) {
                        $workRoster->is_recurring = (bool) $request->is_recurring;
                        $workRoster->save();
                    }

                    // Validate: deny overlapping shifts for the same employee on the same date
                    $overlapExists = WorkRosterEmployee::query()
                        ->where('employee_id', $employee->id)
                        ->whereHas('workRoster', function ($q) use ($request, $startTime, $endTime) {
                            $q->where('date', $request->shift_date)
                              ->where(function ($qq) use ($startTime, $endTime) {
                                  $qq->where('start_time', '<', $endTime)
                                     ->where('end_time', '>', $startTime);
                              });
                        })
                        ->exists();

                    if ($overlapExists) {
                        throw new HttpResponseException(response()->json([
                            'success' => false,
                            'code' => 'DUPLICATE_WORKSHIFT',
                            'message' => 'Shift overlaps an existing shift for the employee on the selected date.',
                        ], 409));
                    }

                    // Validate: deny duplicate assignment of the same roster to the same employee
                    $alreadyAssigned = WorkRosterEmployee::query()
                        ->where('work_roster_id', $workRoster->id)
                        ->where('employee_id', $employee->id)
                        ->exists();

                    if ($alreadyAssigned) {
                        throw new HttpResponseException(response()->json([
                            'success' => false,
                            'code' => 'DUPLICATE_ROSTER',
                            'message' => 'This roster has already been assigned to the employee.',
                        ], 409));
                    }

                    // Attach employee record to roster (create only after validations)
                    try {
                        $workRosterEmployee = WorkRosterEmployee::create([
                            'company_id' => $workRoster->company_id,
                            'branch_id' => $workRoster->branch_id,
                            'work_roster_id' => $workRoster->id,
                            'employee_id' => $employee->id,
                            'working_shift_id' => $workingShift->id,
                            'note' => $request->notes,
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);
                    } catch (\Illuminate\Database\QueryException $exception) {
                        if ((int) $exception->getCode() === 23000) {
                            throw new HttpResponseException(response()->json([
                                'success' => false,
                                'code' => 'DUPLICATE_ROSTER',
                                'message' => 'This roster has already been assigned to the employee.',
                            ], 409));
                        }
                        throw $exception;
                    }
                    
                    // Log the creation for debugging
                    Log::info('WorkRosterEmployee created/updated', [
                        'work_roster_id' => $workRoster->id,
                        'employee_id' => $employee->id,
                        'working_shift_id' => $workingShift->id,
                        'company_id' => $workRoster->company_id,
                        'branch_id' => $workRoster->branch_id
                    ]);

                    // Optionally append break duration info to note if provided
                    if ($request->filled('break_duration')) {
                        $appendNote = 'Break duration: ' . $request->break_duration . ' mins';
                        $workRosterEmployee->note = $workRosterEmployee->note ? $workRosterEmployee->note . ' | ' . $appendNote : $appendNote;
                        $workRosterEmployee->save();
                    }

                    $result['roster'] = $workRoster;
                    $result['roster_employee'] = $workRosterEmployee;
                    $result['employee'] = [
                        'id' => $employee->id,
                        'name' => $employee->name,
                        'email' => $employee->email
                    ];
                }

                return $result;
            },
            'Timesheet stored successfully',
            'Timesheet could not be stored'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(WorkRoster $workRoster)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(WorkRoster $workRoster)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, WorkRoster $workRoster)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(WorkRoster $workRoster)
    {
        //
    }
}
