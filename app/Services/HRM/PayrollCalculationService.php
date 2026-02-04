<?php

namespace App\Services\HRM;

use App\Models\HRM\EmployeeContract;
use App\Models\HRM\EmployeeLoan;
use App\Models\HRM\EmployeeAdvanceSalary;
use App\Models\HRM\EmployeeAttendance;
use App\Models\HRM\PayrollPeriod;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class PayrollCalculationService
{
    /**
     * Calculate basic salary and allowances from active employee contract
     */
    public function calculateBasicSalary(User $user, PayrollPeriod $payrollPeriod)
    {
        $activeContract = EmployeeContract::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $payrollPeriod->end_date)
            ->where(function ($query) use ($payrollPeriod) {
                $query->whereNull('end_date')
                    ->orWhere('end_date', '>=', $payrollPeriod->start_date);
            })
            ->first();

        // Debug logging for contract validation
        if ($user->id == 2) {
            Log::info('Contract validation for user ' . $user->id, [
                'contract_found' => $activeContract ? true : false,
                'contract_id' => $activeContract->id ?? null,
                'contract_status' => $activeContract->status ?? null,
                'contract_start_date' => $activeContract->start_date ?? null,
                'contract_end_date' => $activeContract->end_date ?? null,
                'payroll_period_start' => $payrollPeriod->start_date,
                'payroll_period_end' => $payrollPeriod->end_date,
                'validation_query' => [
                    'status_approved' => 'approved',
                    'start_date_condition' => 'start_date <= ' . $payrollPeriod->end_date,
                    'end_date_condition' => $activeContract ? 
                        ($activeContract->end_date ? 'end_date >= ' . $payrollPeriod->start_date : 'end_date is null') 
                        : 'N/A'
                ]
            ]);
        }

        if (!$activeContract) {
            return [];
        }

        $components = [];

        // Add basic salary from contract if available
        if ($activeContract->basic_salary) {
            $components[] = [
                'component_type' => 'earning',
                'name' => 'Basic Salary',
                'amount' => $activeContract->basic_salary,
                'source_type' => 'contract',
                'source_id' => $activeContract->id,
                'salary_component_id' => null
            ];
        }

        // Add all earning-type salary components from contract (allowances)
        // The type and name are in salary_components table, so we need to use whereHas
        $earningComponents = $activeContract->salaryComponents()
            ->with('salaryComponent')
            ->whereHas('salaryComponent', function ($query) {
                $query->where('type', 'earning')
                    ->where(function ($q) {
                        $q->where('name', '!=', 'Basic Salary')
                            ->where('name', '!=', 'basic salary');
                    });
            })
            ->get();

        foreach ($earningComponents as $component) {
            $components[] = [
                'component_type' => 'earning',
                'name' => $component->salaryComponent->name ?? 'Allowance',
                'amount' => $component->amount,
                'source_type' => 'contract',
                'source_id' => $activeContract->id,
                'salary_component_id' => $component->salary_component_id
            ];
        }

        // Fallback to basic salary from salary components if not set in contract
        if (empty($components) || !$activeContract->basic_salary) {
            $basicSalaryComponent = $activeContract->salaryComponents()
                ->with('salaryComponent')
                ->whereHas('salaryComponent', function ($query) {
                    $query->where('type', 'earning')
                        ->where(function ($q) {
                            $q->where('name', 'Basic Salary')
                                ->orWhere('name', 'basic salary');
                        });
                })
                ->first();

            if ($basicSalaryComponent) {
                $components[] = [
                    'component_type' => 'earning',
                    'name' => 'Basic Salary',
                    'amount' => $basicSalaryComponent->amount,
                    'source_type' => 'contract',
                    'source_id' => $activeContract->id,
                    'salary_component_id' => $basicSalaryComponent->salary_component_id
                ];
            }
        }

        return $components;
    }

    /**
     * Calculate overtime based on attendance records
     */
    public function calculateOvertime(User $user, PayrollPeriod $payrollPeriod)
    {
        // Get all attendance records for the period (including those with 0 overtime for debugging)
        $allAttendances = EmployeeAttendance::where('user_id', $user->id)
            ->whereBetween('attendance_date', [$payrollPeriod->start_date, $payrollPeriod->end_date])
            ->with(['attendancePolicy'])
            ->get();

        // Filter for attendances with actual overtime hours
        $attendances = $allAttendances->filter(function ($attendance) {
            return $attendance->overtime_hours && $attendance->overtime_hours > 0;
        });

        // Debug logging for user 2
        if ($user->id == 2) {
            Log::info('Overtime calculation for user ' . $user->id, [
                'period_start' => $payrollPeriod->start_date,
                'period_end' => $payrollPeriod->end_date,
                'total_attendances' => $allAttendances->count(),
                'attendances_with_overtime' => $attendances->count(),
                'attendance_data' => $allAttendances->map(function ($att) {
                    return [
                        'date' => $att->attendance_date,
                        'overtime_hours' => $att->overtime_hours,
                        'check_in' => $att->check_in_time,
                        'check_out' => $att->check_out_time,
                        'policy_id' => $att->attendance_policy_id
                    ];
                })->toArray()
            ]);
        }

        if ($attendances->isEmpty()) {
            return [];
        }

        // Get active contract for overtime rates and hourly rate
        $activeContract = EmployeeContract::where('user_id', $user->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $payrollPeriod->end_date)
            ->where(function ($query) use ($payrollPeriod) {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $payrollPeriod->start_date);
            })
            ->first();

        if (!$activeContract || !$activeContract->hourly_rate) {
            // Debug logging for missing contract
            if ($user->id == 2) {
                Log::info('No active contract or hourly rate found for user ' . $user->id, [
                    'contract_found' => $activeContract ? true : false,
                    'hourly_rate' => $activeContract->hourly_rate ?? null
                ]);
            }
            return [];
        }

        $overtimeItems = [];
        foreach ($attendances as $attendance) {
            $attendanceDate = Carbon::parse($attendance->attendance_date);
            $isWeekend = $attendanceDate->isWeekend();
            
            // Get overtime rates with fallback to attendance policy, then contract defaults
            $regularRate = $this->getOvertimeRate($attendance, $activeContract, 'regular');
            $weekendRate = $this->getOvertimeRate($attendance, $activeContract, 'weekend');
            $maxRate = $activeContract->max_overtime_rate ?? 100;

            $rate = $isWeekend ? $weekendRate : $regularRate;
            $rate = min($rate, $maxRate);

            // Calculate overtime amount: hourly_rate * overtime_hours * (rate/100)
            $overtimeAmount = $activeContract->hourly_rate * $attendance->overtime_hours * ($rate / 100);

            $overtimeItems[] = [
                'component_type' => 'earning',
                'name' => 'Overtime - ' . $attendanceDate->format('Y-m-d'),
                'amount' => round($overtimeAmount, 2),
                'source_type' => 'attendance',
                'source_id' => $attendance->id,
                'salary_component_id' => null,
                'meta' => [
                    'overtime_hours' => $attendance->overtime_hours,
                    'hourly_rate' => $activeContract->hourly_rate,
                    'rate_percentage' => $rate,
                    'is_weekend' => $isWeekend
                ]
            ];
        }

        return $overtimeItems;
    }

    /**
     * Get overtime rate from attendance policy or contract fallback
     */
    private function getOvertimeRate($attendance, $contract, $type)
    {
        // Try to get rate from attendance policy first
        if ($attendance->attendancePolicy) {
            if ($type === 'regular') {
                $policyRate = $attendance->attendancePolicy->regular_overtime_rate;
                if ($policyRate) {
                    return $policyRate * 100; // Convert from decimal to percentage
                }
            } elseif ($type === 'weekend') {
                $policyRate = $attendance->attendancePolicy->weekend_overtime_rate;
                if ($policyRate) {
                    return $policyRate * 100; // Convert from decimal to percentage
                }
            }
        }

        // Fallback to contract rates
        if ($type === 'regular') {
            return $contract->regular_overtime_rate ?? 50;
        } elseif ($type === 'weekend') {
            return $contract->weekend_overtime_rate ?? 75;
        }

        return 50; // Default fallback
    }

    /**
     * Calculate loan deductions for the period
     */
    public function calculateLoanDeductions(User $user, PayrollPeriod $payrollPeriod)
    {
        $loans = EmployeeLoan::where('user_id', $user->id)
            ->where('status', 'approved')
            ->where(function($query) {
                $query->where('remaining_amount', '>', 0)
                      ->orWhereNull('remaining_amount');
            })
            ->get();

        // Temporary debugging
        if ($user->id == 2) { // Assuming user_id 2 is the test user
            Log::info('Loan query for user ' . $user->id, [
                'loans_count' => $loans->count(),
                'loans_data' => $loans->toArray()
            ]);
        }

        if ($loans->isEmpty()) {
            return [];
        }

        $loanItems = [];
        foreach ($loans as $loan) {
            $remainingAmount = $loan->remaining_amount ?? $loan->amount; // Use full amount if remaining is null
            $paidInstallments = $loan->paid_installments ?? 0;
            $totalInstallments = $loan->installment_count ?? 0;
            
            // Calculate deduction based on payment method
            if ($loan->paying_method === 'deduction-from-salary') {
                // For deduction-from-salary, check if installment data is provided
                if ($loan->installment_count > 0 && $loan->installment > 0) {
                    // Calculate per installment amount
                    $perInstallmentAmount = $loan->installment;
                    
                    // Check if there are remaining installments to pay
                    if ($paidInstallments < $totalInstallments) {
                        $deductionAmount = min($perInstallmentAmount, $remainingAmount);
                    } else {
                        $deductionAmount = 0; // All installments already paid
                    }
                } else {
                    // Fallback: deduct full remaining amount in one go
                    $deductionAmount = $remainingAmount;
                }
            } elseif ($loan->paying_method === 'installment') {
                // For installment method, use the installment amount
                $monthlyInstallment = $loan->installment ?? 0;
                $deductionAmount = min($monthlyInstallment, $remainingAmount);
            } else {
                // For other methods (on-date), no deduction from salary
                $deductionAmount = 0;
            }

            if ($deductionAmount > 0) {
                $loanItems[] = [
                    'component_type' => 'deduction',
                    'name' => 'Loan Deduction - ' . ($loan->loan_type ?? 'General') . ' (Installment ' . ($paidInstallments + 1) . '/' . $totalInstallments . ')',
                    'amount' => $deductionAmount,
                    'source_type' => 'loan',
                    'source_id' => $loan->id,
                    'salary_component_id' => null,
                    'meta' => [
                        'loan_id' => $loan->id,
                        'paid_installments' => $paidInstallments,
                        'total_installments' => $totalInstallments,
                        'remaining_amount' => $remainingAmount,
                        'installment_amount' => $loan->installment
                    ]
                ];
            }
        }

        return $loanItems;
    }

    /**
     * Calculate advance salary deductions for the period
     */
    public function calculateAdvanceSalaryDeductions(User $user, PayrollPeriod $payrollPeriod)
    {
        // Extract year and month from payroll period start date
        $periodYear = Carbon::parse($payrollPeriod->start_date)->year;
        $periodMonth = Carbon::parse($payrollPeriod->start_date)->month;

        $advanceSalaries = EmployeeAdvanceSalary::where('user_id', $user->id)
            ->whereHas('salaryAdvanceItems', function ($query) use ($periodYear, $periodMonth) {
                $query->where('status', 'approved')
                    ->where('year', $periodYear)
                    ->where('month', $periodMonth);
            })
            ->with(['salaryAdvanceItems' => function ($query) use ($periodYear, $periodMonth) {
                $query->where('status', 'approved')
                    ->where('year', $periodYear)
                    ->where('month', $periodMonth);
            }])
            ->get();

        // Temporary debugging
        if ($user->id == 2) { // Assuming user_id 2 is the test user
            Log::info('Advance salary query for user ' . $user->id, [
                'period_year' => $periodYear,
                'period_month' => $periodMonth,
                'advances_count' => $advanceSalaries->count(),
                'advances_data' => $advanceSalaries->toArray()
            ]);
        }

        if ($advanceSalaries->isEmpty()) {
            return [];
        }

        $advanceItems = [];
        foreach ($advanceSalaries as $advanceSalary) {
            foreach ($advanceSalary->salaryAdvanceItems as $item) {
                $advanceItems[] = [
                    'component_type' => 'deduction',
                    'name' => 'Advance Salary - ' . $item->year . '-' . str_pad($item->month, 2, '0', STR_PAD_LEFT),
                    'amount' => $item->amount,
                    'source_type' => 'advance_salary',
                    'source_id' => $item->id,
                    'salary_component_id' => null
                ];
            }
        }

        return $advanceItems;
    }

    /**
     * Get all payroll components for an employee in a period
     */
    public function calculateAllComponents(User $user, PayrollPeriod $payrollPeriod)
    {
        $components = [];

        // Basic Salary and Allowances from contract
        $contractComponents = $this->calculateBasicSalary($user, $payrollPeriod);
        $components = array_merge($components, $contractComponents);

        // Overtime
        $overtimeComponents = $this->calculateOvertime($user, $payrollPeriod);
        $components = array_merge($components, $overtimeComponents);

        // Loan Deductions
        $loanDeductions = $this->calculateLoanDeductions($user, $payrollPeriod);
        $components = array_merge($components, $loanDeductions);

        // Advance Salary Deductions
        $advanceDeductions = $this->calculateAdvanceSalaryDeductions($user, $payrollPeriod);
        $components = array_merge($components, $advanceDeductions);

        // Temporary debugging - add debug info for user 2
        if ($user->id == 2) {
            $components[] = [
                'component_type' => 'debug',
                'name' => 'DEBUG - Loan Deductions Found: ' . count($loanDeductions),
                'amount' => 0,
                'source_type' => 'debug',
                'source_id' => null,
                'salary_component_id' => null
            ];
            $components[] = [
                'component_type' => 'debug',
                'name' => 'DEBUG - Advance Deductions Found: ' . count($advanceDeductions),
                'amount' => 0,
                'source_type' => 'debug',
                'source_id' => null,
                'salary_component_id' => null
            ];
        }

        return $components;
    }
}
