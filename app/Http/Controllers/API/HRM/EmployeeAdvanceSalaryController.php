<?php

namespace App\Http\Controllers\API\HRM;

use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Admin\StatusTracking;
use App\Models\HRM\EmployeeAdvanceSalary;
use Illuminate\Http\Request;

class EmployeeAdvanceSalaryController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return EmployeeAdvanceSalary::query()
                    ->with(['user.employee', 'salaryAdvanceItems'])
                    ->with(['createdBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }, 'updatedBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }])
                    ->get();
            },
            'Employee Advance Salary fetched successfully',
            'Employee Advance Salary could not be fetched, Please try again!'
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
            'user_id' => 'required|exists:users,id',
            'remarks' => 'nullable',
            'assigned_to' => 'required|exists:users,id',
            'advance_items' => 'required|array',
            'advance_items.*.year' => 'required|integer',
            'advance_items.*.month' => 'required|integer',
            'advance_items.*.amount' => 'required|numeric',
            'advance_items.*.status' => 'required|in:pending,approved,rejected',
            'advance_items.*.approved_by' => 'nullable|exists:users,id',
            'advance_items.*.approved_at' => 'nullable|date',
            'advance_items.*.rejected_by' => 'nullable|exists:users,id',
            'advance_items.*.rejected_at' => 'nullable|date',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $employeeAdvanceSalary = new EmployeeAdvanceSalary();
                $employeeAdvanceSalary->user_id = $request->user_id;
                $employeeAdvanceSalary->remarks = $request->remarks;
                $employeeAdvanceSalary->status = 'pending'; // Default status
                $employeeAdvanceSalary->save();

                foreach (request('advance_items') as $advanceItem) {
                    $employeeAdvanceSalary->salaryAdvanceItems()->create($advanceItem);
                }

                StatusTracking::query()->create([
                    'tracking_through' => 'employee_advance_salary',
                    'source_id' => $employeeAdvanceSalary->id,
                    'source_type' => EmployeeAdvanceSalary::class,
                    'status' => StatusEnum::Pending->value,
                    'remarks' => $request->remarks,
                ]);

                return $employeeAdvanceSalary->load(['user.employee', 'salaryAdvanceItems']);
            },
            'Employee Advance Salary created successfully',
            'Employee Advance Salary could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(EmployeeAdvanceSalary $employeeAdvanceSalary)
    {
        return $this->doDBTransaction(
            function () use ($employeeAdvanceSalary) {
                return $employeeAdvanceSalary->load(['user.employee', 'salaryAdvanceItems'])
                    ->load(['createdBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }, 'updatedBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }]);
            },
            'Employee Advance Salary fetched successfully',
            'Employee Advance Salary could not be fetched, Please try again!'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(EmployeeAdvanceSalary $employeeAdvanceSalary)
    {
        return $this->doDBTransaction(
            function () use ($employeeAdvanceSalary) {
                return $employeeAdvanceSalary->load(['user.employee', 'salaryAdvanceItems'])
                    ->load(['createdBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }, 'updatedBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }]);
            },
            'Employee Advance Salary fetched successfully',
            'Employee Advance Salary could not be fetched, Please try again!'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, EmployeeAdvanceSalary $employeeAdvanceSalary)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'remarks' => 'nullable|string',
            'assigned_to' => 'required|exists:users,id',
            'advance_items' => 'required|array',
            'advance_items.*.id' => 'nullable|exists:employee_advance_salary_details,id',
            'advance_items.*.year' => 'required|integer',
            'advance_items.*.month' => 'required|integer|min:1|max:12',
            'advance_items.*.amount' => 'required|numeric|min:0',
            'advance_items.*.status' => 'required|in:pending,approved,rejected',
            'advance_items.*.approved_by' => 'nullable|exists:users,id',
            'advance_items.*.approved_at' => 'nullable|date',
            'advance_items.*.rejected_by' => 'nullable|exists:users,id',
            'advance_items.*.rejected_at' => 'nullable|date',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $employeeAdvanceSalary) {
                $employeeAdvanceSalary->user_id = $request->user_id;
                $employeeAdvanceSalary->remarks = $request->remarks;
                $employeeAdvanceSalary->save();

                $existingItemIds = $employeeAdvanceSalary->salaryAdvanceItems()->pluck('id')->toArray();
                $requestItemIds = collect($request->advance_items)->pluck('id')->filter()->toArray();

                // Delete items that are no longer in the request
                $itemsToDelete = array_diff($existingItemIds, $requestItemIds);
                if (!empty($itemsToDelete)) {
                    $employeeAdvanceSalary->salaryAdvanceItems()->whereIn('id', $itemsToDelete)->delete();
                }

                // Update or create advance items
                foreach ($request->advance_items as $advanceItem) {
                    if (isset($advanceItem['id'])) {
                        // Update existing item
                        $employeeAdvanceSalary->salaryAdvanceItems()
                            ->where('id', $advanceItem['id'])
                            ->update($advanceItem);
                    } else {
                        // Create new item
                        $employeeAdvanceSalary->salaryAdvanceItems()->create($advanceItem);
                    }
                }

                return $employeeAdvanceSalary->load(['user.employee', 'salaryAdvanceItems'])
                    ->load(['createdBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }, 'updatedBy' => function($query) {
                        $query->select('id', 'name', 'email');
                    }]);
            },
            'Employee Advance Salary updated successfully',
            'Employee Advance Salary could not be updated'
        );
    }

    /**
     * Update advance salary status
     */
    public function updateEmployeeAdvanceSalaryStatus(Request $request, EmployeeAdvanceSalary $employeeAdvanceSalary)
    {
        $request->validate([
            'status' => 'required|in:pending,approved,rejected',
            'notes' => 'nullable|string|max:500'
        ]);

        // Check if status transition is allowed
        if ($request->status === 'approved' && !$employeeAdvanceSalary->canBeApproved()) {
            return $this->sendError('Cannot approve advance salary. Current status: ' . $employeeAdvanceSalary->status, 422);
        }

        if ($request->status === 'rejected' && !$employeeAdvanceSalary->canBeCancelled()) {
            return $this->sendError('Cannot reject advance salary. Current status: ' . $employeeAdvanceSalary->status, 422);
        }

        return $this->doDBTransaction(
            function () use ($request, $employeeAdvanceSalary) {
                $oldStatus = $employeeAdvanceSalary->status;
                $employeeAdvanceSalary->status = $request->status;
                
                if (auth()->check()) {
                    $employeeAdvanceSalary->updated_by = auth()->id();
                }
                
                $employeeAdvanceSalary->save();

                // Load relationships for response
                $employeeAdvanceSalary->load(['user.employee', 'salaryAdvanceItems']);

                return [
                    'advance_salary' => $employeeAdvanceSalary,
                    'old_status' => $oldStatus,
                    'new_status' => $employeeAdvanceSalary->status,
                    'message' => 'Advance salary status updated successfully'
                ];
            },
            'Advance salary status updated successfully',
            'Failed to update advance salary status'
        );
    }

    /**
     * Bulk update advance salary status
     */
    public function bulkUpdateStatus(Request $request)
    {
        $request->validate([
            'advance_salary_ids' => 'required|array|min:1',
            'advance_salary_ids.*' => 'required|integer|exists:employee_advance_salaries,id',
            'status' => 'required|in:pending,approved,rejected',
            'notes' => 'nullable|string|max:500'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $updatedCount = 0;
                $skippedCount = 0;
                $results = [];

                foreach ($request->advance_salary_ids as $advanceSalaryId) {
                    $advanceSalary = EmployeeAdvanceSalary::find($advanceSalaryId);
                    
                    if (!$advanceSalary) {
                        $skippedCount++;
                        continue;
                    }

                    // Check if status transition is allowed
                    if ($request->status === 'approved' && !$advanceSalary->canBeApproved()) {
                        $skippedCount++;
                        continue;
                    }

                    if ($request->status === 'rejected' && !$advanceSalary->canBeCancelled()) {
                        $skippedCount++;
                        continue;
                    }

                    $oldStatus = $advanceSalary->status;
                    $advanceSalary->status = $request->status;
                    
                    if (auth()->check()) {
                        $advanceSalary->updated_by = auth()->id();
                    }
                    
                    $advanceSalary->save();
                    $updatedCount++;

                    $results[] = [
                        'id' => $advanceSalary->id,
                        'old_status' => $oldStatus,
                        'new_status' => $advanceSalary->status
                    ];
                }

                return [
                    'results' => $results,
                    'updated_count' => $updatedCount,
                    'skipped_count' => $skippedCount,
                    'total_requested' => count($request->advance_salary_ids)
                ];
            },
            'Bulk status update completed successfully',
            'Failed to update bulk status'
        );
    }

    /**
     * Get advance salary status statistics
     */
   public function getStatusStatistics()
{
    return $this->doDBTransaction(
        function () {
            $statistics = EmployeeAdvanceSalary::query()
                ->selectRaw('
                    COUNT(*) as total,
                    SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN status = "approved" THEN 1 ELSE 0 END) as approved,
                    SUM(CASE WHEN status = "rejected" THEN 1 ELSE 0 END) as rejected
                ')
                ->first();
            return $this->sendResponse($statistics, 'Advance salary statistics retrieved successfully');
        },
        'Advance salary statistics retrieved successfully',
        'Advance salary statistics could not be fetched'
    );
}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(EmployeeAdvanceSalary $employeeAdvanceSalary)
    {
        return $this->doDBTransaction(
            function () use ($employeeAdvanceSalary) {
                // Delete associated salary advance items first
                $employeeAdvanceSalary->salaryAdvanceItems()->delete();
                
                // Delete the main record
                $employeeAdvanceSalary->delete();
            },
            'Employee Advance Salary deleted successfully',
            'Employee Advance Salary could not be deleted'
        );
    }
}
