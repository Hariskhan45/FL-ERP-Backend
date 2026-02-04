<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Finance\AccountingConfiguration;
use App\Models\HRM\EmployeeCommission;
use Illuminate\Http\Request;

class EmployeeCommissionController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                return EmployeeCommission::query()
                  ->with('user.employee', 'saleInvoice', 'approvedBy', 'rejectedBy')
                  ->when($request->user_id, function ($q) use ($request) {
                        $q->where('user_id', $request->user_id);
                    })
                  ->get();
            },
            'Employee Commission fetched successfully',
            'Employee Commission could not be fetched'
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
            'commission_reason' => 'required',
            'commission_date' => 'required|date',
            'sale_invoice_id' => 'nullable|exists:sale_invoices,id',
            'amount' => 'required|numeric',
            'description' => 'nullable',
            'status' => 'nullable|in:pending,approved,in-review,rejected',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $employeeCommission = new EmployeeCommission();
                $employeeCommission->user_id = $request->user_id;
                $employeeCommission->commission_reason = $request->commission_reason;
                $employeeCommission->commission_date = $request->commission_date;
                $employeeCommission->sale_invoice_id = $request->sale_invoice_id;
                $employeeCommission->amount = $request->amount;
                $employeeCommission->description = $request->description;
                $employeeCommission->status = $request->status ?? 'pending';
                $employeeCommission->save();

                return $employeeCommission;
            },
            'Employee Commission created successfully',
            'Employee Commission could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(EmployeeCommission $employeeCommission)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(EmployeeCommission $employeeCommission)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, EmployeeCommission $employeeCommission)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(EmployeeCommission $employeeCommission)
    {
        //
    }

    public function updateEmployeeCommissionStatus(Request $request, EmployeeCommission $employeeCommission)
    {
        $request->validate([
            'status' => 'required|in:pending,approved,in-review,rejected',
            'remarks' => 'required|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $employeeCommission) {

                // Prevent updates if the loan is already approved or rejected
                if (in_array($employeeCommission->status, ['approved', 'rejected'])) {
                    throw new \Exception('You cannot change the status of an approved or rejected commission.');
                }

                $employeeCommission->status = $request->status;
                $employeeCommission->remarks = $request->remarks;
                $employeeCommission->approved_by = $request->status==='approved' ? auth()->id() : null;
                $employeeCommission->rejected_by = $request->status==='rejected' ? auth()->id() : null;
                $employeeCommission->save();

                if ($request->status === 'approved') {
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
                        'Employee commission approved and Account Payable credited',
                        $employeeCommission->amount,
                        'employee_commission',
                        EmployeeCommission::class,
                        $employeeCommission->id
                    );
                }

                return $employeeCommission;
            },
            'Employee commission status updated successfully',
            'Employee commission status could not be updated'
        );
    }
}
