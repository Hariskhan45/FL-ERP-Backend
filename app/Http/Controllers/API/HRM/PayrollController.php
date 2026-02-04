<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\PayrollPeriod;
use App\Models\HRM\PayrollRecord;
use App\Models\HRM\PayrollRecordItem;
use App\Models\HRM\EmployeeLoan;
use App\Models\HRM\EmployeeAttendance;
use App\Models\User;
use App\Services\HRM\PayrollCalculationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PayrollController extends BaseAPIController
{
    protected $payrollCalculationService;

    public function __construct(PayrollCalculationService $payrollCalculationService)
    {
        $this->payrollCalculationService = $payrollCalculationService;
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $loggedInUser = auth()->user();

        $payrollRecords = PayrollRecord::with(['user', 'user.employee', 'payrollPeriod'])
            ->where('company_id', $loggedInUser->company_id)
            ->where('branch_id', $loggedInUser->branch_id)
            ->get();

        $data = $payrollRecords->map(function ($record) {
            return [
                'id' => $record->id,
                'status' => $record->status,
                'status_display' => $record->status_display,
                'can_be_edited' => $record->canBeEdited(),
                'can_be_processed' => $record->canBeProcessed(),
                'can_be_paid' => $record->canBePaid(),
                'can_be_cancelled' => $record->canBeCancelled(),
                'is_bulk_generated' => $record->is_bulk_generated,
                'user' => [
                    'name' => $record->user->name ?? '',
                    'email' => $record->user->email ?? '',
                    'employee' => [
                        'employee_code' => $record->user->employee->employee_code ?? '',
                        'phone' => $record->user->employee->phone ?? '',
                    ]
                ],
                'total_earnings' => $record->total_earnings,
                'total_deductions' => $record->total_deductions,
                'net_salary' => $record->net_salary,
                'salary_month' => $record->payrollPeriod->name ?? ''
            ];
        });

        return $this->sendResponse($data, 'Payrolls retrieved successfully.');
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
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(PayrollRecord $payrollRecord)
    {
        $payrollRecord->load(['user.employee', 'payrollPeriod', 'items']);
        
        return $this->sendResponse($payrollRecord, 'Payroll record retrieved successfully.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PayrollRecord $payrollRecord)
    {
        $payrollRecord->load(['user.employee', 'payrollPeriod', 'items']);
        
        return $this->sendResponse($payrollRecord, 'Payroll record retrieved for editing.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PayrollRecord $payrollRecord)
    {
        $request->validate([
            'total_earnings' => 'required|numeric|min:0',
            'total_deductions' => 'required|numeric|min:0',
            'net_salary' => 'required|numeric|min:0',
            'earnings' => 'nullable|array',
            'earnings.*.name' => 'required|string',
            'earnings.*.amount' => 'required|numeric|min:0',
            'deductions' => 'nullable|array',
            'deductions.*.name' => 'required|string',
            'deductions.*.amount' => 'required|numeric|min:0',
        ]);

        // Check if payroll is bulk generated - if so, prevent editing
        if ($payrollRecord->is_bulk_generated) {
            return $this->sendError('This payroll was generated in bulk mode and cannot be edited. Please generate payroll individually for editing capabilities.', 403);
        }

        return $this->doDBTransaction(
            function () use ($request, $payrollRecord) {
                // Update the main payroll record
                $payrollRecord->total_earnings = $request->total_earnings;
                $payrollRecord->total_deductions = $request->total_deductions;
                $payrollRecord->net_salary = $request->net_salary;
                
                if (auth()->check()) {
                    $payrollRecord->updated_by = auth()->id();
                }
                
                $payrollRecord->save();
                
                // Update payroll record items if provided
                if ($request->has('earnings') || $request->has('deductions')) {
                    // Note: payroll_record_items table doesn't exist, skipping item creation
                }
                
                // Reload relationships
                $payrollRecord->load(['user.employee', 'payrollPeriod']);
                
                return $payrollRecord;
            },
            'Payroll record updated successfully',
            'Payroll record could not be updated'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PayrollRecord $payrollRecord)
    {
        return $this->doDBTransaction(
            function () use ($payrollRecord) {
                // Delete the payroll record
                $payrollRecord->delete();
                
                return $payrollRecord;
            },
            'Payroll record deleted successfully',
            'Payroll record could not be deleted'
        );
    }

    public function generatePayroll(Request $request)
    {
        $loggedInUser = auth()->user();
        $validatedData = $request->validate([
            'payroll_period_id' => 'required|integer|exists:payroll_periods,id',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        $payrollPeriod = PayrollPeriod::query()->findOrFail($validatedData['payroll_period_id']);
        $userIds = $validatedData['user_ids'] ?? [];
        
        // Determine if this is bulk generation (more than one employee)
        $isBulkGeneration = count($userIds) > 1;

        if (empty($userIds)) {
            $employees = User::with(['employee', 'salaryComponents'])->get();
            // If no specific users selected, treat as bulk if more than 1 employee
            $isBulkGeneration = $employees->count() > 1;
        } else {
            $employees = User::with(['employee', 'salaryComponents'])
                ->whereIn('id', $userIds)
                ->get();
        }

        $ignoredUsers = [];
        $processedUsers = [];

        foreach ($employees as $employee) {
            if ($employee->employee && 
                $loggedInUser->company_id === $employee->employee->company_id and 
                $loggedInUser->branch_id === $employee->employee->branch_id) {
                
                // Calculate all components using the service
                $components = $this->payrollCalculationService->calculateAllComponents($employee, $payrollPeriod);
                
                if (empty($components)) {
                    $ignoredUsers[] = $employee;
                    continue;
                }

                // Calculate totals
                $totalEarnings = collect($components)
                    ->where('component_type', 'earning')
                    ->sum('amount');
                $totalDeductions = collect($components)
                    ->where('component_type', 'deduction')
                    ->sum('amount');
                $netSalary = $totalEarnings - $totalDeductions;

                // Create or update payroll record
                $payrollRecord = PayrollRecord::query()->updateOrCreate(
                    [
                        'user_id' => $employee->id,
                        'payroll_period_id' => $payrollPeriod->id
                    ],
                    [
                        'company_id' => $employee->company_id,
                        'branch_id' => $employee->branch_id,
                        'total_earnings' => $totalEarnings,
                        'total_deductions' => $totalDeductions,
                        'net_salary' => $netSalary,
                        'status' => 'draft', // Set initial status to draft
                        'is_bulk_generated' => $isBulkGeneration
                    ]
                );

                // Note: payroll_record_items table doesn't exist, skipping item creation
                
                // Track loans to update remaining amounts
                $loanIdsToUpdate = [];
                
                // Process loan deductions for remaining amount update
                foreach ($components as $component) {
                    if ($component['source_type'] === 'loan') {
                        $loanIdsToUpdate[] = $component['source_id'];
                    }
                }

                // Update remaining amounts and installment tracking for deducted loans
                if (!empty($loanIdsToUpdate)) {
                    EmployeeLoan::whereIn('id', $loanIdsToUpdate)
                        ->where('user_id', $employee->id)
                        ->get()
                        ->each(function ($loan) use ($components) {
                            $deductionAmount = collect($components)
                                ->where('source_type', 'loan')
                                ->where('source_id', $loan->id)
                                ->sum('amount');
                            
                            $newRemaining = max(0, $loan->remaining_amount - $deductionAmount);
                            
                            // Update installment tracking
                            $paidInstallments = $loan->paid_installments ?? 0;
                            $totalDeducted = ($loan->total_deducted ?? 0) + $deductionAmount;
                            
                            // Increment paid installments if this is an installment-based loan
                            if ($loan->paying_method === 'deduction-from-salary' && 
                                $loan->installment_count > 0 && 
                                $deductionAmount > 0 && 
                                $paidInstallments < $loan->installment_count) {
                                $paidInstallments++;
                            }
                            
                            $loan->update([
                                'remaining_amount' => $newRemaining,
                                'paid_installments' => $paidInstallments,
                                'total_deducted' => $totalDeducted
                            ]);
                        });
                }

                $processedUsers[] = $employee;
            } else {
                $ignoredUsers[] = $employee;
            }
        }

        $response = [
            'processed_users' => count($processedUsers),
            'ignored_users' => count($ignoredUsers),
            'payroll_period' => $payrollPeriod,
            'is_bulk_generation' => $isBulkGeneration,
            'hide_salary_components' => $isBulkGeneration,
            'message' => $isBulkGeneration ? 
                'Payroll generated for multiple employees. Salary calculated as per contract. Payroll is not editable for bulk generation.' :
                'Payroll generated successfully.'
        ];

        if (count($ignoredUsers) > 0) {
            $response['ignored_users_details'] = $ignoredUsers;
            return $this->sendResponse($response, 'Payroll generated with some users ignored due to company/branch mismatch or no components.');
        } else {
            return $this->sendResponse($response, $response['message']);
        }
    }

    public function getPayrollRecords(Request $request)
    {
        $validatedData = $request->validate([
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        $loggedInUser = auth()->user();

        $userIds = $validatedData['user_ids'] ?? [];

        if (empty($userIds)) {
            $payrollRecords = PayrollRecord::query()
                ->with(['user', 'payrollPeriod'])
                ->withWhereHas('user', function ($query) use ($loggedInUser) {
                    $query->where('company_id', $loggedInUser->company_id)
                        ->where('branch_id', $loggedInUser->branch_id);
                })
                ->get();
        } else {
            $payrollRecords = PayrollRecord::query()
                ->with(['user', 'payrollPeriod'])
                ->withWhereHas('user', function ($query) use ($loggedInUser) {
                    $query->where('company_id', $loggedInUser->company_id)
                        ->where('branch_id', $loggedInUser->branch_id);
                })
                ->whereIn('user_id', $userIds)
                ->get();
        }

        return response()->json($payrollRecords);
    }

    /**
     * Calculate default payroll components for employees
     */
    public function employeeComponent(Request $request)
    {
        $validatedData = $request->validate([
            'employee_ids' => 'required|array',
            'employee_ids.*' => 'integer|exists:users,id',
            'salary_month' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        return $this->doDBTransaction(
            function () use ($validatedData) {
                $employees = User::with(['employee', 'salaryComponents'])
                    ->whereIn('id', $validatedData['employee_ids'])
                    ->get();

                $results = [];
                $totalEarnings = 0;
                $totalDeductions = 0;

                foreach ($employees as $employee) {
                    // Find or create payroll period for the date range
                    $payrollPeriod = PayrollPeriod::firstOrCreate(
                        [
                            'start_date' => $validatedData['start_date'],
                            'end_date' => $validatedData['end_date'],
                        ],
                        [
                            'name' => $validatedData['salary_month']
                        ]
                    );

                    // Get all components using the calculation service
                    $components = $this->payrollCalculationService->calculateAllComponents($employee, $payrollPeriod);

                    // Get attendance summary for the period
                    $attendanceSummary = $this->getAttendanceSummary($employee, $validatedData['start_date'], $validatedData['end_date']);

                    // Separate earnings and deductions
                    $earnings = collect($components)->where('component_type', 'earning')->values();
                    $deductions = collect($components)->where('component_type', 'deduction')->values();

                    // Calculate employee totals
                    $employeeEarnings = $earnings->sum('amount');
                    $employeeDeductions = $deductions->sum('amount');
                    $employeeNetSalary = $employeeEarnings - $employeeDeductions;

                    // Accumulate grand totals
                    $totalEarnings += $employeeEarnings;
                    $totalDeductions += $employeeDeductions;

                    $results[] = [
                        'user_id' => $employee->id,
                        'user' => $employee,
                        'earnings' => $earnings,
                        'deductions' => $deductions,
                        'attendance_summary' => $attendanceSummary,
                        'total_earnings' => $employeeEarnings,
                        'total_deductions' => $employeeDeductions,
                        'net_salary' => $employeeNetSalary,
                        'components_count' => count($components)
                    ];
                }

                return [
                    'payroll_period' => [
                        'salary_month' => $validatedData['salary_month'],
                        'start_date' => $validatedData['start_date'],
                        'end_date' => $validatedData['end_date']
                    ],
                    'employees' => $results,
                    'grand_totals' => [
                        'total_earnings' => $totalEarnings,
                        'total_deductions' => $totalDeductions,
                        'net_salary' => $totalEarnings - $totalDeductions
                    ]
                ];
            },
            'Default components calculated successfully',
            'Failed to calculate default components'
        );
    }

    /**
     * Update payroll status
     */
    public function updateStatus(Request $request, $payrollRecordId)
    {
        $request->validate([
            'status' => 'required|in:draft,approved,processed,paid,cancelled',
            'notes' => 'nullable|string|max:500'
        ]);

        $loggedInUser = auth()->user();
        
        // Debug logging
        Log::info('Payroll status update attempt', [
            'payroll_record_id' => $payrollRecordId,
            'user_id' => $loggedInUser->id,
            'company_id' => $loggedInUser->company_id,
            'branch_id' => $loggedInUser->branch_id,
            'requested_status' => $request->status
        ]);
        
        // Find the payroll record by payroll period ID (frontend sends payroll period ID)
        $payrollRecord = PayrollRecord::where('payroll_period_id', $payrollRecordId)
            ->where('user_id', $loggedInUser->id)
            ->first();

        if (!$payrollRecord) {
            // Check if payroll period exists
            $payrollPeriod = \App\Models\HRM\PayrollPeriod::find($payrollRecordId);
            if ($payrollPeriod) {
                Log::error('Payroll period exists but no payroll record found for user', [
                    'payroll_period_id' => $payrollRecordId,
                    'payroll_period_name' => $payrollPeriod->name,
                    'user_id' => $loggedInUser->id,
                    'message' => 'You must generate payroll first to create payroll records for this user'
                ]);
                
                return $this->sendError('Payroll period found but no payroll record exists for your account. Please generate payroll first. Payroll Period ID: ' . $payrollRecordId, 404);
            }
            
            Log::error('Payroll period not found', [
                'payroll_period_id' => $payrollRecordId,
                'user_id' => $loggedInUser->id
            ]);
            
            return $this->sendError('Payroll period not found. ID: ' . $payrollRecordId, 404);
        }

        // Check if status transition is allowed
        if (!$this->canTransitionToStatus($payrollRecord, $request->status)) {
            return $this->sendError('Cannot transition to ' . $request->status . ' from current status ' . $payrollRecord->status, 422);
        }

        return $this->doDBTransaction(
            function () use ($request, $payrollRecord) {
                $oldStatus = $payrollRecord->status;
                $payrollRecord->status = $request->status;
                
                if (auth()->check()) {
                    $payrollRecord->updated_by = auth()->id();
                }
                
                $payrollRecord->save();

                // Load relationships for response (removed 'items' as table doesn't exist)
                $payrollRecord->load(['user.employee', 'payrollPeriod']);

                return [
                    'payroll_record' => $payrollRecord,
                    'old_status' => $oldStatus,
                    'new_status' => $payrollRecord->status,
                    'message' => 'Payroll status updated successfully'
                ];
            },
            'Payroll status updated successfully',
            'Failed to update payroll status'
        );
    }

    /**
     * Bulk update payroll status
     */
    public function bulkUpdateStatus(Request $request)
    {
        $request->validate([
            'payroll_ids' => 'required|array',
            'payroll_ids.*' => 'integer|exists:payroll_records,id',
            'status' => 'required|in:draft,approved,processed,paid,cancelled',
            'notes' => 'nullable|string|max:500'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $loggedInUser = auth()->user();
                $updatedRecords = [];
                $failedRecords = [];

                $payrollRecords = PayrollRecord::whereIn('id', $request->payroll_ids)
                    ->where('company_id', $loggedInUser->company_id)
                    ->where('branch_id', $loggedInUser->branch_id)
                    ->get();

                foreach ($payrollRecords as $payrollRecord) {
                    if ($this->canTransitionToStatus($payrollRecord, $request->status)) {
                        $oldStatus = $payrollRecord->status;
                        $payrollRecord->status = $request->status;
                        $payrollRecord->updated_by = auth()->id();
                        $payrollRecord->save();
                        
                        $updatedRecords[] = [
                            'id' => $payrollRecord->id,
                            'old_status' => $oldStatus,
                            'new_status' => $payrollRecord->status
                        ];
                    } else {
                        $failedRecords[] = [
                            'id' => $payrollRecord->id,
                            'current_status' => $payrollRecord->status,
                            'reason' => 'Cannot transition to ' . $request->status
                        ];
                    }
                }

                return [
                    'updated_count' => count($updatedRecords),
                    'failed_count' => count($failedRecords),
                    'updated_records' => $updatedRecords,
                    'failed_records' => $failedRecords,
                    'message' => 'Bulk status update completed'
                ];
            },
            'Bulk status update completed successfully',
            'Failed to complete bulk status update'
        );
    }

    /**
     * Check if status transition is allowed
     */
    private function canTransitionToStatus(PayrollRecord $payrollRecord, string $newStatus): bool
    {
        $currentStatus = $payrollRecord->status;
        
        // Define allowed transitions
        $allowedTransitions = [
            'draft' => ['approved', 'cancelled'],
            'approved' => ['processed', 'cancelled', 'draft'],
            'processed' => ['paid', 'cancelled', 'approved'],
            'paid' => [], // No transitions allowed from paid
            'cancelled' => ['draft'] // Only allow reactivation to draft
        ];

        return in_array($newStatus, $allowedTransitions[$currentStatus] ?? []);
    }

    /**
     * Get payroll statistics by status
     */
    public function getStatusStatistics(Request $request)
    {
        $loggedInUser = auth()->user();
        
        $query = PayrollRecord::where('company_id', $loggedInUser->company_id)
            ->where('branch_id', $loggedInUser->branch_id);

        // Filter by date range if provided
        if ($request->has('start_date') && $request->has('end_date')) {
            $query->whereHas('payrollPeriod', function ($q) use ($request) {
                $q->where('start_date', '>=', $request->start_date)
                  ->where('end_date', '<=', $request->end_date);
            });
        }

        $statistics = $query->selectRaw('
            status,
            COUNT(*) as count,
            SUM(total_earnings) as total_earnings,
            SUM(total_deductions) as total_deductions,
            SUM(net_salary) as total_net_salary
        ')
        ->groupBy('status')
        ->get()
        ->map(function ($stat) {
            return [
                'status' => $stat->status,
                'status_display' => match($stat->status) {
                    'draft' => 'Draft',
                    'approved' => 'Approved',
                    'processed' => 'Processed',
                    'paid' => 'Paid',
                    'cancelled' => 'Cancelled',
                    default => ucfirst($stat->status)
                },
                'count' => (int) $stat->count,
                'total_earnings' => (float) $stat->total_earnings,
                'total_deductions' => (float) $stat->total_deductions,
                'total_net_salary' => (float) $stat->total_net_salary,
            ];
        });

        return $this->sendResponse($statistics, 'Payroll statistics retrieved successfully.');
    }

    /**
     * Generate payroll for a single employee (editable)
     */
    public function generateSingleEmployeePayroll(Request $request)
    {
        $loggedInUser = auth()->user();
        $validatedData = $request->validate([
            'payroll_period_id' => 'required|integer|exists:payroll_periods,id',
            'user_id' => 'required|integer|exists:users,id',
        ]);

        $payrollPeriod = PayrollPeriod::query()->findOrFail($validatedData['payroll_period_id']);
        $employee = User::with(['employee', 'salaryComponents'])
            ->findOrFail($validatedData['user_id']);

        // Verify employee belongs to same company and branch
        if (!$employee->employee || 
            $loggedInUser->company_id !== $employee->employee->company_id || 
            $loggedInUser->branch_id !== $employee->employee->branch_id) {
            return $this->sendError('Employee not found or does not belong to your company/branch.', 403);
        }

        return $this->doDBTransaction(
            function () use ($employee, $payrollPeriod) {
                // Calculate all components using the service
                $components = $this->payrollCalculationService->calculateAllComponents($employee, $payrollPeriod);
                
                if (empty($components)) {
                    return $this->sendError('No salary components found for this employee.', 400);
                }

                // Separate earnings and deductions
                $earnings = collect($components)->where('component_type', 'earning')->values();
                $deductions = collect($components)->where('component_type', 'deduction')->values();

                // Calculate totals
                $totalEarnings = $earnings->sum('amount');
                $totalDeductions = $deductions->sum('amount');
                $netSalary = $totalEarnings - $totalDeductions;

                // Create or update payroll record (not bulk generated)
                $payrollRecord = PayrollRecord::query()->updateOrCreate(
                    [
                        'user_id' => $employee->id,
                        'payroll_period_id' => $payrollPeriod->id
                    ],
                    [
                        'company_id' => $employee->company_id,
                        'branch_id' => $employee->branch_id,
                        'total_earnings' => $totalEarnings,
                        'total_deductions' => $totalDeductions,
                        'net_salary' => $netSalary,
                        'status' => 'draft',
                        'is_bulk_generated' => false // Single employee payroll is editable
                    ]
                );

                // Note: payroll_record_items table doesn't exist, skipping item creation
                
                // Track loans to update remaining amounts
                $loanIdsToUpdate = [];
                
                // Process loan deductions for remaining amount update
                foreach ($components as $component) {
                    if ($component['source_type'] === 'loan') {
                        $loanIdsToUpdate[] = $component['source_id'];
                    }
                }

                // Update remaining amounts and installment tracking for deducted loans
                if (!empty($loanIdsToUpdate)) {
                    EmployeeLoan::whereIn('id', $loanIdsToUpdate)
                        ->where('user_id', $employee->id)
                        ->get()
                        ->each(function ($loan) use ($components) {
                            $deductionAmount = collect($components)
                                ->where('source_type', 'loan')
                                ->where('source_id', $loan->id)
                                ->sum('amount');
                            
                            $newRemaining = max(0, $loan->remaining_amount - $deductionAmount);
                            
                            // Update installment tracking
                            $paidInstallments = $loan->paid_installments ?? 0;
                            $totalDeducted = ($loan->total_deducted ?? 0) + $deductionAmount;
                            
                            // Increment paid installments if this is an installment-based loan
                            if ($loan->paying_method === 'deduction-from-salary' && 
                                $loan->installment_count > 0 && 
                                $deductionAmount > 0 && 
                                $paidInstallments < $loan->installment_count) {
                                $paidInstallments++;
                            }
                            
                            $loan->update([
                                'remaining_amount' => $newRemaining,
                                'paid_installments' => $paidInstallments,
                                'total_deducted' => $totalDeducted
                            ]);
                        });
                }

                // Load relationships for response
                $payrollRecord->load(['user.employee', 'payrollPeriod', 'items']);

                return [
                    'payroll_record' => $payrollRecord,
                    'earnings' => $earnings,
                    'deductions' => $deductions,
                    'is_bulk_generation' => false,
                    'hide_salary_components' => false,
                    'message' => 'Single employee payroll generated successfully. This payroll is editable.'
                ];
            },
            'Single employee payroll generated successfully',
            'Failed to generate single employee payroll'
        );
    }

    /**
     * Get attendance summary for an employee within a date range
     */
    private function getAttendanceSummary(User $user, $startDate, $endDate)
    {
        $attendances = EmployeeAttendance::where('user_id', $user->id)
            ->whereBetween('attendance_date', [$startDate, $endDate])
            ->with(['attendancePolicy'])
            ->get();

        return [
            'total_days' => $attendances->count(),
            'present_days' => $attendances->count(), // All records are considered present
            'on_time' => $attendances->where('attendance_status', 'on-time')->count(),
            'late' => $attendances->where('attendance_status', 'late')->count(),
            'early' => $attendances->where('attendance_status', 'early')->count(),
            'total_overtime_hours' => $attendances->sum('overtime_hours'),
            'average_overtime_hours' => $attendances->avg('overtime_hours'),
            'overtime_days' => $attendances->where('overtime_hours', '>', 0)->count(),
            'attendance_policy' => $attendances->first()?->attendancePolicy ? [
                'id' => $attendances->first()->attendancePolicy->id,
                'name' => $attendances->first()->attendancePolicy->name ?? 'Default Policy',
                'working_hours_per_day' => $attendances->first()->attendancePolicy->working_hours_per_day,
                'regular_overtime_rate' => $attendances->first()->attendancePolicy->regular_overtime_rate,
                'weekend_overtime_rate' => $attendances->first()->attendancePolicy->weekend_overtime_rate,
                'min_overtime_hours' => $attendances->first()->attendancePolicy->min_overtime_hours,
            ] : null,
            'daily_breakdown' => $attendances->map(function ($attendance) {
                return [
                    'date' => $attendance->attendance_date,
                    'check_in_time' => $attendance->check_in_time,
                    'check_out_time' => $attendance->check_out_time,
                    'attendance_status' => $attendance->attendance_status,
                    'overtime_hours' => $attendance->overtime_hours,
                ];
            })->toArray()
        ];
    }

    /**
     * Check if employee has active contract for payroll period
     */
    public function checkEmployeeContract(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|integer|exists:users,id',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        $employee = User::findOrFail($request->employee_id);
        
        // Find or create payroll period for the date range
        $payrollPeriod = PayrollPeriod::firstOrCreate(
            [
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
            ],
            [
                'name' => 'Custom Period ' . $request->start_date . ' to ' . $request->end_date
            ]
        );

        // Check for active contract using the same logic as payroll calculation
        $activeContract = \App\Models\HRM\EmployeeContract::where('user_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $payrollPeriod->end_date)
            ->where(function ($query) use ($payrollPeriod) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $payrollPeriod->start_date);
            })
            ->first();

        $hasContract = $activeContract !== null;
        
        return response()->json([
            'success' => true,
            'data' => [
                'employee_id' => $employee->id,
                'employee_name' => $employee->name,
                'has_active_contract' => $hasContract,
                'contract_details' => $hasContract ? [
                    'id' => $activeContract->id,
                    'start_date' => $activeContract->start_date,
                    'end_date' => $activeContract->end_date,
                    'status' => $activeContract->status,
                    'basic_salary' => $activeContract->basic_salary,
                    'contract_type' => $activeContract->contract_type
                ] : null,
                'payroll_period' => [
                    'start_date' => $payrollPeriod->start_date,
                    'end_date' => $payrollPeriod->end_date
                ],
                'message' => $hasContract ? 
                    'Employee has an active contract for this period' : 
                    'Employee does not have an active contract for this period. Please create a contract first.'
            ]
        ]);
    }
}
