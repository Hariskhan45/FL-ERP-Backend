<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\EmployeeContract;
use App\Models\HRM\EmployeeLoan;
use App\Models\Purchase\VendorBill;
use Illuminate\Http\Request;

class EmployeeLoanController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                return EmployeeLoan::query()
                    ->with('user.employee', 'approvedBy', 'rejectedBy')
                    ->when($request->user_id, function ($q) use ($request) {
                        $q->where('user_id', $request->user_id);
                    })
                    ->get();
            },
            'Employee loans retrieved successfully',
            'Employee loans could not be retrieved'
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
            'user_id' => 'required|integer',
            'loan_date' => 'required|date',
            'amount' => 'required|numeric',
            'paying_method' => 'required|in:on-date,deduction-from-salary,installment',
            'description' => 'nullable',
            'deadline' => 'nullable',
            'installment' => 'nullable|integer',
            'installment_count' => 'nullable|integer',
            'confirm_zero_salary' => 'nullable|boolean',
        ]);

        // Retrieve Active Contract
        $activeContract = EmployeeContract::where('user_id', $request->user_id)
            ->where('status', 'approved')
            ->where('start_date', '<=', $request->loan_date)
            ->where(function ($q) use ($request) {
                $q->whereNull('end_date')
                  ->orWhere('end_date', '>=', $request->loan_date);
            })
            ->latest('start_date')
            ->first();

        $basicSalary = $activeContract ? $activeContract->basic_salary : 0;

        // Check negative salary
        if ($basicSalary < 0) {
             return response()->json([
                'success' => false,
                'message' => 'Cannot proceed with loan: Employee has negative basic salary.',
            ], 422);
        }

        // Check zero salary
        if ($basicSalary == 0 && !$request->boolean('confirm_zero_salary')) {
             return response()->json([
                'success' => false,
                'message' => 'Your salary is 0. Do you want to continue?',
                'code' => 'CONFIRM_ZERO_SALARY',
                'require_confirmation' => true
            ], 422);
        }

        // Validate loan amount vs basic salary for deduction-from-salary
        if ($request->paying_method === 'deduction-from-salary' && $request->amount > $basicSalary) {
            return response()->json([
                'success' => false,
                'message' => 'Loan amount cannot be greater than basic salary when paying method is deduction from salary.',
            ], 422);
        }

        return $this->doDBTransaction(
            function () use ($request) {
              	//dd($request->all());
                $employeeLoan = new EmployeeLoan();
                $employeeLoan->user_id = $request->user_id;
                $employeeLoan->loan_date = $request->loan_date;
                $employeeLoan->amount = $request->amount;
                $employeeLoan->paying_method = $request->paying_method;
                $employeeLoan->description = $request->description;
                $employeeLoan->installment = $request->installment;
                $employeeLoan->installment_count = $request->installment_count;
                $employeeLoan->remaining_amount = $request->amount;
                $employeeLoan->deadline = $request->deadline;
                $employeeLoan->status = 'pending';
                $employeeLoan->save();

              	return $employeeLoan;

            },
            'Employee loan created successfully',
            'Employee loan could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(EmployeeLoan $employeeLoan)
    {
        return $this->doDBTransaction(
            function () use ($employeeLoan) {
                return $employeeLoan->load('user.employee', 'approvedBy', 'rejectedBy');
            },
            'Employee loan retrieved successfully',
            'Employee loan could not be retrieved'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(EmployeeLoan $employeeLoan)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, EmployeeLoan $employeeLoan)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(EmployeeLoan $employeeLoan)
    {
        //
    }

    public function updateEmployeeLoanStatus(Request $request, EmployeeLoan $employeeLoan)
    {
        $request->validate([
            'status' => 'required|in:pending,approved,in-review,rejected',
            'remarks' => 'required|string',
            'paying_from_account_id' => 'nullable|integer|exists:accounts,id',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $employeeLoan) {

                // Prevent updates if the loan is already approved or rejected
                if (in_array($employeeLoan->status, ['approved', 'rejected'])) {
                    throw new \Exception('You cannot change the status of an approved or rejected loan.');
                }

                $employeeLoan->status = $request->status;
                $employeeLoan->remarks = $request->remarks;
                
                if ($request->status === 'approved' && is_null($employeeLoan->remaining_amount)) {
                    $employeeLoan->remaining_amount = $employeeLoan->amount;
                }

                $employeeLoan->approved_by = $request->status==='approved' ? auth()->id() : null;
                $employeeLoan->rejected_by = $request->status==='rejected' ? auth()->id() : null;
                $employeeLoan->save();

                if ($request->status === 'approved') {
                    // Get the Loans account (code: 114500)
                    $loansAccount = \App\Models\Finance\Account::where('code', '114500')->first();
                    if (!$loansAccount) {
                        throw new \Exception('Loans account not found. Please ensure account with code 114500 exists.');
                    }

                    // Check balance if paying_from_account_id is provided
                    if ($request->paying_from_account_id) {
                        $payingAccount = \App\Models\Finance\Account::find($request->paying_from_account_id);
                        if (!$payingAccount) {
                            throw new \Exception('Paying account not found.');
                        }

                        // Calculate account balance
                        $balance = $this->calculateAccountBalance($payingAccount);
                        
                        // Check if balance is zero or insufficient
                        if ($balance <= 0) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Selected account has 0 balance. Please perform a Contra Transaction to get balance.',
                                'error_code' => 'INSUFFICIENT_BALANCE'
                            ], 400);
                        }

                        if ($balance < $employeeLoan->amount) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Insufficient balance in selected account.',
                                'error_code' => 'INSUFFICIENT_BALANCE'
                            ], 400);
                        }

                        // Create double-entry transaction
                        // Debit the paying account (decrease)
                        $this->doAccountTransaction(
                            $request->paying_from_account_id,
                            $payingAccount->accountType->decrease_on, // 'debit' for assets
                            'Loan payment to employee - ' . $employeeLoan->user->name,
                            $employeeLoan->amount,
                            'employee_loan',
                            EmployeeLoan::class,
                            $employeeLoan->id
                        );

                        // Credit the Loans account (increase)
                        $this->doAccountTransaction(
                            $loansAccount->id,
                            $loansAccount->accountType->increase_on, // 'debit' for assets (loans are asset)
                            'Loan payment to employee - ' . $employeeLoan->user->name,
                            $employeeLoan->amount,
                            'employee_loan',
                            EmployeeLoan::class,
                            $employeeLoan->id
                        );
                    } else {
                        // Original logic if no paying account specified
                        $accountPayable = AccountingConfiguration::query()
                            ->where('accounting_category', 'purchases')
                            ->where('name', 'payable_account_id')
                            ->first();
                        if (!$accountPayable) {
                            throw new \Exception('Please select an account for payable.');
                        }

                        $this->doAccountTransaction(
                            $accountPayable->account_id,
                            $accountPayable->increase,
                            'Employee loan approved and Account Payable credited',
                            $employeeLoan->amount,
                            'employee_loan',
                            EmployeeLoan::class,
                            $employeeLoan->id
                        );
                    }
                }
                return $employeeLoan;
            },
            'Employee loan status updated successfully',
            'Employee loan status could not be updated'
        );
    }

    /**
     * Calculate account balance based on transactions
     */
    private function calculateAccountBalance($account)
    {
        $transactions = \App\Models\Finance\AccountTransaction::where('account_id', $account->id)
            ->where('company_id', $account->company_id)
            ->get();

        $debitTotal = $transactions->where('type', 'debit')->sum('amount');
        $creditTotal = $transactions->where('type', 'credit')->sum('amount');

        // Calculate balance based on account type
        if ($account->accountType->increase_on === 'debit') {
            // For assets and expenses
            return $debitTotal - $creditTotal;
        } else {
            // For liabilities, equity, and income
            return $creditTotal - $debitTotal;
        }
    }
}
