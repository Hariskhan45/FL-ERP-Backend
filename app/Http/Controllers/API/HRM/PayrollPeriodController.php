<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\HRM\PayrollPeriod;
use App\Models\HRM\PayrollRecord;
use Illuminate\Http\Request;

class PayrollPeriodController extends BaseAPIController
{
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
                'id' => $record->payroll_period_id,
                'payroll_record_id' => $record->id,
                'status' => $record->status,
                'status_display' => $record->status_display ?? $record->status,
                'user' => [
                    'name' => $record->user->name ?? '',
                    'email' => $record->user->email ?? '',
                    'employee' => [
                        'employee_code' => $record->user->employee->employee_code ?? '',
                        'phone' => $record->user->employee->phone ?? '',
                    ]
                ],
                'gross_salary' => $record->total_earnings,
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
        $request->validate([
            'name' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'user_id' => 'nullable|integer|exists:users,id',
            'department_id' => 'nullable|integer|exists:departments,id',
            'designation_id' => 'nullable|integer|exists:designations,id',
            'total_earnings' => 'nullable|numeric',
            'total_deductions' => 'nullable|numeric',
            'net_salary' => 'nullable|numeric',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $payrollPeriod = new PayrollPeriod();
                $payrollPeriod->name = $request->name;
                $payrollPeriod->start_date = $request->start_date;
                $payrollPeriod->end_date = $request->end_date;
                if ($request->has('company_id')) {
                    $payrollPeriod->company_id = $request->company_id;
                }
                if ($request->has('branch_id')) {
                    $payrollPeriod->branch_id = $request->branch_id;
                }
                if (auth()->check()) {
                    $payrollPeriod->created_by = auth()->id();
                    $payrollPeriod->updated_by = auth()->id();
                }
                $payrollPeriod->save();

                $createdRecord = null;
                if ($request->user_id) {
                    $earnings = collect($request->earnings ?? []);
                    $deductions = collect($request->deductions ?? []);
                    $totalEarnings = $request->total_earnings ?? $earnings->sum('amount');
                    $totalDeductions = $request->total_deductions ?? $deductions->sum('amount');
                    $netSalary = $request->net_salary ?? ($totalEarnings - $totalDeductions);

                    $record = \App\Models\HRM\PayrollRecord::query()
                        ->where('user_id', $request->user_id)
                        ->where('payroll_period_id', $payrollPeriod->id)
                        ->first();

                    if (!$record) {
                        $record = new \App\Models\HRM\PayrollRecord();
                        $record->user_id = $request->user_id;
                        $record->payroll_period_id = $payrollPeriod->id;
                    }
                    if ($request->has('company_id')) {
                        $record->company_id = $request->company_id;
                    }
                    if ($request->has('branch_id')) {
                        $record->branch_id = $request->branch_id;
                    }
                    if ($request->has('department_id')) {
                        $record->department_id = $request->department_id;
                    }
                    if ($request->has('designation_id')) {
                        $record->designation_id = $request->designation_id;
                    }
                    $record->total_earnings = $totalEarnings;
                    $record->total_deductions = $totalDeductions;
                    $record->net_salary = $netSalary;
                    if (auth()->check()) {
                        $record->created_by = auth()->id();
                        $record->updated_by = auth()->id();
                    }
                    $record->save();

                    // PayrollRecordItem functionality removed - table doesn't exist
                    $createdRecord = $record;
                }

                return [
                    'payroll_period' => $payrollPeriod,
                    'payroll_record' => $createdRecord,
                ];
            },
            'Payroll period created successfully',
            'Payroll period could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, $payrollPeriodId)
    {
        // Bypass company/branch scopes to allow viewing existing periods
        $payrollPeriod = PayrollPeriod::withoutGlobalScopes()->find($payrollPeriodId);
        if (!$payrollPeriod) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Payroll period not found');
        }
        
        $userId = $request->query('user_id');
        if ($userId) {
            $user = \App\Models\User::with(['employee', 'salaryComponents'])->find($userId);
            if (!$user) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('User not found');
            }
            $record = \App\Models\HRM\PayrollRecord::query()
                ->where('user_id', $user->id)
                ->where('payroll_period_id', $payrollPeriod->id)
                ->first();
            $items = collect(); // items functionality removed - table doesn't exist
            $earnings = collect(); // empty since items table doesn't exist
            $deductions = collect(); // empty since items table doesn't exist
            $totalEarnings = $record ? (float) $record->total_earnings : (float) ($earnings->sum('amount') ?: $user->salaryComponents->where('type','earning')->sum('amount'));
            $totalDeductions = $record ? (float) $record->total_deductions : (float) ($deductions->sum('amount') ?: $user->salaryComponents->where('type','deduction')->sum('amount'));
            $netSalary = $record ? (float) $record->net_salary : (float) ($totalEarnings - $totalDeductions);
            
            return [
                'payroll_period' => $payrollPeriod,
                'user' => $user,
                'earnings' => $earnings,
                'deductions' => $deductions,
                'totals' => [
                    'total_earnings' => $totalEarnings,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                ],
                'payroll_record' => $record,
            ];
        }
        
        $records = \App\Models\HRM\PayrollRecord::query()
            ->with(['user.employee'])
            ->where('payroll_period_id', $payrollPeriod->id)
            ->get();
            
        return [
            'payroll_period' => $payrollPeriod,
            'payroll_records' => $records,
        ];
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($payrollPeriodId)
    {
        $payrollPeriod = PayrollPeriod::withoutGlobalScopes()->find($payrollPeriodId);
        if (!$payrollPeriod) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Payroll period not found');
        }
        
        return $this->sendResponse($payrollPeriod, 'Payroll period retrieved for editing.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $payrollPeriodId)
    {
        $request->validate([
            'name' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $payrollPeriodId) {
                $payrollPeriod = PayrollPeriod::withoutGlobalScopes()->findOrFail($payrollPeriodId);
                
                $payrollPeriod->name = $request->name;
                $payrollPeriod->start_date = $request->start_date;
                $payrollPeriod->end_date = $request->end_date;
                
                if (auth()->check()) {
                    $payrollPeriod->updated_by = auth()->id();
                }
                
                $payrollPeriod->save();
                
                return $payrollPeriod;
            },
            'Payroll period updated successfully',
            'Payroll period could not be updated'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($payrollPeriodId)
    {
        return $this->doDBTransaction(
            function () use ($payrollPeriodId) {
                $payrollPeriod = PayrollPeriod::withoutGlobalScopes()->findOrFail($payrollPeriodId);
                
                // Delete associated payroll records first
                $payrollRecords = PayrollRecord::where('payroll_period_id', $payrollPeriodId)->get();
                foreach ($payrollRecords as $record) {
                    // Note: payroll_record_items table doesn't exist, skipping item deletion
                    $record->delete();
                }
                
                // Delete the payroll period
                $payrollPeriod->delete();
                
                return response()->noContent();
            },
            'Payroll period deleted successfully',
            'Payroll period could not be deleted'
        );
    }
}
