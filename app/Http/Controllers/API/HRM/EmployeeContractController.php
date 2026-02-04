<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\EmployeeContract;
use App\Models\HRM\EmployeeSalaryComponent;
use Illuminate\Http\Request;

class EmployeeContractController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return EmployeeContract::with([
                    'user.employee',
                    'salaryComponents.salaryComponent'
                ])->get();
            },
            'Employee Contracts fetched successfully',
            'Employee Contracts could not be fetched, Please try again!'
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'contract_type' => 'required|in:permanent,temporary,contractual,internship',
            'work_type' => 'nullable|in:remote,onsite,hybrid',
            'attendance_policy_id' => 'nullable|exists:attendance_policies,id',
            'basic_salary' => 'nullable|numeric|min:0',
            'earning_components' => 'nullable|array',
            'earning_components.*.component_id' => 'required|exists:salary_components,id',
            'earning_components.*.amount' => 'required|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:pending,approved,rejected',
            'remarks' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                // Get the user_id from employee
                $employee = \App\Models\HRM\Employee::find($request->employee_id);
                
                if (!$employee) {
                    throw new \Exception("Employee with ID {$request->employee_id} not found");
                }
                
                if (!$employee->user_id) {
                    throw new \Exception("Employee with ID {$request->employee_id} has no associated user_id");
                }
                
                $contract = EmployeeContract::create([
                    'company_id' => auth()->user()->company_id ?? null,
                    'branch_id' => auth()->user()->branch_id ?? null,
                    'user_id' => $employee->user_id,
                    'contract_date' => now()->toDateString(),
                    'start_date' => $request->start_date,
                    'end_date' => $request->end_date ?: null, // Convert empty string to null
                    'contract_type' => $request->contract_type,
                    'work_type' => $request->work_type,
                    'basic_salary' => $request->basic_salary,
                    'status' => $request->status ?? 'pending',
                    'remarks' => $request->remarks,
                    'created_by' => auth()->id(),
                    'updated_by' => auth()->id(),
                ]);

                if (!$contract || !$contract->id) {
                    throw new \Exception("Contract creation failed - no contract ID returned");
                }

                // Store earning components if provided
                if ($request->has('earning_components') && is_array($request->earning_components)) {
                    foreach ($request->earning_components as $component) {
                        EmployeeSalaryComponent::create([
                            'company_id' => auth()->user()->company_id ?? null,
                            'branch_id' => auth()->user()->branch_id ?? null,
                            'user_id' => $employee->user_id,
                            'employee_contract_id' => $contract->id,
                            'salary_component_id' => $component['component_id'],
                            'amount' => $component['amount'],
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);
                    }
                }

                return $contract->load([
                    'user.employee',
                    'salaryComponents.salaryComponent'
                ]);
            },
            'Employee Contract created successfully',
            'Employee Contract could not be created, Please try again!'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(EmployeeContract $employeeContract)
    {
        return $this->doDBTransaction(
            function () use ($employeeContract) {
                return $employeeContract->load([
                    'user.employee',
                    'salaryComponents.salaryComponent'
                ]);
            },
            'Employee Contract fetched successfully',
            'Employee Contract could not be fetched, Please try again!'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, EmployeeContract $employeeContract)
    {
        $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'contract_type' => 'required|in:permanent,temporary,contractual,internship',
            'work_type' => 'nullable|in:remote,onsite,hybrid',
            'attendance_policy_id' => 'nullable|exists:attendance_policies,id',
            'basic_salary' => 'nullable|numeric|min:0',
            'earning_components' => 'nullable|array',
            'earning_components.*.component_id' => 'required|exists:salary_components,id',
            'earning_components.*.amount' => 'required|numeric|min:0',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'status' => 'nullable|in:pending,approved,rejected',
            'remarks' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $employeeContract) {
                // Get the user_id from employee
                $employee = \App\Models\HRM\Employee::find($request->employee_id);
                
                $employeeContract->update([
                    'user_id' => $employee->user_id,
                    'start_date' => $request->start_date,
                    'end_date' => $request->end_date ?: null, // Convert empty string to null
                    'contract_type' => $request->contract_type,
                    'work_type' => $request->work_type,
                    'basic_salary' => $request->basic_salary,
                    'status' => $request->status,
                    'remarks' => $request->remarks,
                    'updated_by' => auth()->id(),
                ]);

                // Update earning components if provided
                if ($request->has('earning_components') && is_array($request->earning_components)) {
                    // Delete existing components
                    EmployeeSalaryComponent::where('employee_contract_id', $employeeContract->id)->delete();
                    
                    // Create new components
                    foreach ($request->earning_components as $component) {
                        EmployeeSalaryComponent::create([
                            'company_id' => auth()->user()->company_id ?? null,
                            'branch_id' => auth()->user()->branch_id ?? null,
                            'user_id' => $employee->user_id,
                            'employee_contract_id' => $employeeContract->id,
                            'salary_component_id' => $component['component_id'],
                            'amount' => $component['amount'],
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);
                    }
                }

                return $employeeContract->load([
                    'user.employee',
                    'salaryComponents.salaryComponent'
                ]);
            },
            'Employee Contract updated successfully',
            'Employee Contract could not be updated, Please try again!'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(EmployeeContract $employeeContract)
    {
        return $this->doDBTransaction(
            function () use ($employeeContract) {
                $employeeContract->delete();
                return $employeeContract;
            },
            'Employee Contract deleted successfully',
            'Employee Contract could not be deleted, Please try again!'
        );
    }
}
