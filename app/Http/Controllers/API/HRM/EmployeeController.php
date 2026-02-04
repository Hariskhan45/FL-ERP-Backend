<?php

namespace App\Http\Controllers\API\HRM;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\BankAccount;
use App\Models\HRM\Employee;
use App\Models\HRM\PayrollRecord;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class EmployeeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            $users = User::query()
                ->with('employee', 'employee.thumbnail', 'employee.documents', 'employee.department', 'employee.bankAccounts', 'employee.addresses', 'employee.designation', 'employee.country', 'employee.state', 'employee.city', 'registeredBranch')
                ->whereHas('employee')
                ->get();

            // Get user IDs
            $userIds = $users->pluck('id');

            // Fetch latest payroll records for all users efficiently
            // Use a subquery to get the latest payroll record for each user
            $latestPayrolls = PayrollRecord::with('payrollPeriod')
                ->whereIn('user_id', $userIds)
                ->whereIn('id', function ($query) use ($userIds) {
                    $query->select(DB::raw('MAX(id)'))
                        ->from('payroll_records')
                        ->whereIn('user_id', $userIds)
                        ->groupBy('user_id');
                })
                ->get()
                ->keyBy('user_id');

            return $users->map(function ($user) use ($latestPayrolls) {
                $latestPayroll = $latestPayrolls->get($user->id);

                return [
                    'id' => $user->id,
                    'employee_code' => $user->employee->employee_code ?? '',
                    'employee_name' => $user->name ?? '',
                    'employee_email' => $user->email ?? '',
                    'phone_number' => $user->employee->phone ?? '',
                    'total_earning' => $latestPayroll ? ($latestPayroll->total_earnings ?? 0) : 0,
                    'net_salary' => $latestPayroll ? ($latestPayroll->net_salary ?? 0) : 0,
                    'gross_salary' => $latestPayroll ? ($latestPayroll->total_earnings ?? 0) : 0, // Gross salary is typically total_earnings
                    'total_deduction' => $latestPayroll ? ($latestPayroll->total_deductions ?? 0) : 0,
                    'payroll_date' => $latestPayroll && $latestPayroll->payrollPeriod ? ($latestPayroll->payrollPeriod->name ?? '') : '',
                    // Keep original data for backward compatibility
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at,
                    'user_role_id' => $user->user_role_id,
                    'company_id' => $user->company_id,
                    'branch_id' => $user->branch_id,
                    'branch_name' => $user->registeredBranch?->name,
                    'is_active' => $user->is_active,
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                    'deleted_at' => $user->deleted_at,
                    'employee' => $user->employee,
                    'roles' => $user->roles,
                ];
            });
        }, 'Employees retrieved successfully.', 'Employees retrieval failed.');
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
        return $this->doDBTransaction(function () use ($request) {
            if ($request->hasFile('image')) {
                $imageId = uploadMedia($request->file('image'), 'employee');
            } else {
                $imageId = null;
            }

            $registeredBy = auth()->user();
            $user = new User();
            $user->name = $request->name;
            $user->email = $request->email;
            $user->company_id = $registeredBy->company_id;
            $user->branch_id = $request->branch_id ?? $registeredBy->branch_id;
            $user->password = Hash::make($request->password);
//            $user->user_role_id = UserRole::query()->where('name', 'Employee')->first()->id;
            $user->is_active = 1;
            $user->save();

            $user->assignRole('Employee');
            $this->recordActivity($user, 'User created', EventTypeEnum::CREATED->value);

            $employee = new Employee();
            if ($user->id) {
                $employee->user_id = $user->id;
                $employee->image_id = $imageId;
                $employee->department_id = $request->department_id;
                $employee->designation_id = $request->designation_id;
                $employee->country_id = $request->country_id;
                $employee->state_id = $request->state_id;
                $employee->city_id = $request->city_id;
                $employee->address = $request->address;
                $employee->postal_code = $request->postal_code;
                $employee->date_of_joining = $request->date_of_joining;
                $employee->id_number = $request->id_number;
                $employee->passport_number = $request->passport_number;
                $employee->is_sale_person = $request->is_sale_person;
                $employee->employee_code = generateCode('employee')['employee'];
                $employee->phone = $request->phone;
                
                // New fields from the form
                $employee->gender = is_array($request->gender) ? $request->gender['value'] : $request->gender;
                $employee->first_name = $request->first_name;
                $employee->last_name = $request->last_name;
                $employee->description = $request->description;
                $employee->host_country_phone = $request->host_country_phone;
                $employee->origin_country_phone = $request->origin_country_phone;
                $employee->date_of_birth = $request->date_of_birth;
                $employee->host_country_id_number = $request->host_country_id_number;
                $employee->host_country_identity_expiry = $request->host_country_identity_expiry;
                $employee->origin_country_id_number = $request->origin_country_id_number;
                $employee->origin_country_identity_expiry = $request->origin_country_identity_expiry;
                $employee->nationality = is_array($request->nationality) ? $request->nationality['value'] : $request->nationality;
                $employee->passport_expiry = $request->passport_expiry;
                $employee->visa_type = is_array($request->visa_type) ? $request->visa_type['value'] : $request->visa_type;
                $employee->visa_expiry = $request->visa_expiry;
                $employee->labour_card_number = $request->labour_card_number;
                
                $employee->save();

                $this->recordActivity($employee, 'Employee created', EventTypeEnum::CREATED->value);

                Role::query()->upsert([
                    'name' => $employee->designation->name,
                    'department_id' => $request->department_id,
                    'guard_name' => 'web'
                ], ['name', 'guard_name', 'department_id']);

                $user->assignRole($employee->designation->name);

                // Handle addresses - save primary address to employees table and all addresses to addresses table
                if ($request->addresses) {
                    $primaryAddress = null;
                    foreach ($request->addresses as $address) {
                        // Save to addresses table
                        $addressModel = new \App\Models\HRM\Address();
                        $addressModel->relation_type = 5; // 5 for employee (add this to the comment in migration)
                        $addressModel->relation_id = $employee->id;
                        $addressModel->address_type = $address['address_type'] === 'Home' ? 4 : 4; // 4 for other/home
                        $addressModel->country_id = $address['country_id'];
                        $addressModel->state_id = $address['state_id'];
                        $addressModel->city_id = $address['city_id'];
                        $addressModel->postal_code = $address['postal_code'];
                        $addressModel->address = $address['address'];
                        $addressModel->is_active = $address['is_active'];
                        $addressModel->save();

                        // If this is the primary address or first address, save to employees table too
                        if (($address['is_primary'] === 'true' || $address['is_primary'] === true) || $primaryAddress === null) {
                            $primaryAddress = $address;
                        }
                    }

                    // Update employee with primary address details
                    if ($primaryAddress) {
                        $employee->state_id = $primaryAddress['state_id'];
                        $employee->city_id = $primaryAddress['city_id'];
                        $employee->address = $primaryAddress['address'];
                        $employee->postal_code = $primaryAddress['postal_code'];
                        $employee->save();
                    }
                }

                // Handle bank accounts - following same pattern as Vendor/Customer controllers
                $bank_accounts = $request->bank_accounts;
                if ($bank_accounts) {
                    foreach ($bank_accounts as $key => $value) {
                        $bankAccountModel = new BankAccount([
                            'account_of_id' => $employee->id,
                            'account_of' => 4, // 4 = Employee
                            'is_active' => 1,
                        ] + $value); // Spreads all fields from the array (bank_id, account_name, etc.)
                        $bankAccountModel->save();
                        
                        $this->recordActivity($bankAccountModel, 'Bank Account created', EventTypeEnum::CREATED->value);
                    }
                }

                $documents = $request->documents ? $request->documents : [];
                foreach ($documents as $key => $value) {
                    if ($value['document']) {
                        $documentId = uploadMedia($value['document'], 'employee_documents');
                    } else {
                        $documentId = null;
                    }
                    $document = $employee->documents()->create([
                        'document_id' => $documentId,
                        'name' => $value['name'],
                        'description' => $value['description'] ?? '',
                        'is_active' => 1
                    ]);

                    $this->recordActivity($document, 'Document created', EventTypeEnum::CREATED->value);
                }
            }
            return $employee;
        }, 'Employee created successfully.', 'Employee creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        $employeeDetail = User::with([
            'employee',
            'employee.thumbnail',
            'employee.documents',
            'employee.bankAccounts',
            'employee.addresses',
            'employee.designation',
            'employee.department',
            'employee.country',
            'employee.state',
            'employee.city',
            'currentAttendance',
            'registeredBranch'
        ])->find($user->id);
        $this->recordActivity($employeeDetail, 'Employee detail retrieved', EventTypeEnum::RETRIEVED->value);
        return $this->sendResponse($employeeDetail, 'Employee', 200);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        $employeeDetail = User::with([
            'employee',
            'employee.thumbnail',
            'employee.documents',
            'employee.bankAccounts',
            'employee.addresses',
            'employee.designation',
            'employee.department',
            'employee.country',
            'employee.state',
            'employee.city',
            'currentAttendance',
            'registeredBranch'
        ])->find($user->id);
        return $this->sendResponse($employeeDetail, 'Employee');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $employeeId)
    {
        $employee = Employee::query()->where('user_id', $employeeId)->first();
        if (!$employee) {
            return response()->json([
                'success' => false,
                'message' => 'Employee not found'
            ], 500);
        }
        if ($request->hasFile('image')) {
            $imageId = uploadMedia($request->file('image'), 'employee');
        } else {
            $imageId = $employee->image_id;
        }

        DB::beginTransaction();
        try {
            $user = User::query()->find($employee->user_id);
            $user->name = $request->name;
//            $user->email = $request->email;
            if ($request->has('branch_id')) {
                $user->branch_id = $request->branch_id;
            }
            $user->save();

            $this->recordActivity($user, 'User Updated', EventTypeEnum::UPDATED->value);
            if ($user->id) {
                $employee->user_id = $user->id;
                $employee->image_id = $imageId;
                $employee->department_id = $request->department_id;
                $employee->designation_id = $request->designation_id;
                $employee->country_id = $request->country_id;
                $employee->state_id = $request->state_id;
                $employee->city_id = $request->city_id;
                $employee->address = $request->address;
                $employee->postal_code = $request->postal_code;
                $employee->date_of_joining = $request->date_of_joining;
                $employee->id_number = $request->id_number;
                $employee->passport_number = $request->passport_number;
                $employee->is_sale_person = $request->is_sale_person;
                $employee->phone = $request->phone;
                
                // New fields from the form
                $employee->gender = is_array($request->gender) ? $request->gender['value'] : $request->gender;
                $employee->first_name = $request->first_name;
                $employee->last_name = $request->last_name;
                $employee->description = $request->description;
                $employee->host_country_phone = $request->host_country_phone;
                $employee->origin_country_phone = $request->origin_country_phone;
                $employee->date_of_birth = $request->date_of_birth;
                $employee->host_country_id_number = $request->host_country_id;
                $employee->host_country_identity_expiry = $request->host_country_identity_expiry;
                $employee->origin_country_id_number = $request->origin_country_id;
                $employee->origin_country_identity_expiry = $request->origin_country_identity_expiry;
                $employee->nationality = is_array($request->nationality) ? $request->nationality['value'] : $request->nationality;
                $employee->passport_expiry = $request->passport_expiry;
                $employee->visa_type = is_array($request->visa_type) ? $request->visa_type['value'] : $request->visa_type;
                $employee->visa_expiry = $request->visa_expiry;
                $employee->labour_card_number = $request->labour_card_number;
                
                $employee->save();

                // Handle addresses - save primary address to employees table and all addresses to addresses table
                if ($request->addresses) {
                    // First, delete existing addresses for this employee
                    \App\Models\HRM\Address::where('relation_type', 5)
                        ->where('relation_id', $employee->id)
                        ->delete();

                    $primaryAddress = null;
                    foreach ($request->addresses as $address) {
                        // Save to addresses table
                        $addressModel = new \App\Models\HRM\Address();
                        $addressModel->relation_type = 5; // 5 for employee
                        $addressModel->relation_id = $employee->id;
                        $addressModel->address_type = $address['address_type'] === 'Home' ? 4 : 4; // 4 for other/home
                        $addressModel->country_id = $address['country_id'];
                        $addressModel->state_id = $address['state_id'];
                        $addressModel->city_id = $address['city_id'];
                        $addressModel->postal_code = $address['postal_code'];
                        $addressModel->address = $address['address'];
                        $addressModel->is_active = $address['is_active'];
                        $addressModel->save();

                        // If this is the primary address or first address, save to employees table too
                        if (($address['is_primary'] === 'true' || $address['is_primary'] === true) || $primaryAddress === null) {
                            $primaryAddress = $address;
                        }
                    }

                    // Update employee with primary address details
                    if ($primaryAddress) {
                        $employee->state_id = $primaryAddress['state_id'];
                        $employee->city_id = $primaryAddress['city_id'];
                        $employee->address = $primaryAddress['address'];
                        $employee->postal_code = $primaryAddress['postal_code'];
                        $employee->save();
                    }
                }

                $this->recordActivity($employee, 'Employee Updated', EventTypeEnum::UPDATED->value);
                $bank_accounts = collect($request->bank_accounts);
                if (sizeof($bank_accounts) > 0) {
                    foreach ($bank_accounts as $key => $value) {
                        $bankAccount = $employee->bankAccounts()->updateOrCreate([
                            'id' => $value['id']
                        ], [
                            'bank_id' => $value['bank_id'],
                            'account_name' => $value['account_name'],
                            'account_number' => $value['account_number'],
                            'currency_id' => $value['currency_id'],
                            'iban' => $value['iban'],
                            'account_of_id' => $employee->id,
                            'account_of' => 4,
                            'is_active' => 1
                        ]);

                        $this->recordActivity($bankAccount, 'Bank Account Updated', EventTypeEnum::UPDATED->value);
                    }
                }

                $documents = collect($request->documents);
                if (sizeof($documents) > 0) {
                    foreach ($documents as $key => $value) {
                        if (isset($value['document']) and $value['document']) {
                            $documentId = uploadMedia($value['document'], 'employee_documents');
                        } else {
                            $documentId = $value['document_id'];
                        }

                        $document = $employee->documents()->updateOrCreate([
                            'id' => $value['id']
                        ], [
                            'document_id' => $documentId,
                            'name' => $value['name'],
                            'description' => $value['description'],
                            'is_active' => 1
                        ]);

                        $this->recordActivity($document, 'Document Updated', EventTypeEnum::UPDATED->value);
                    }
                }
            }

            DB::commit();
            return response()->json([
                'success' => true,
                'data' => $employee,
                'message' => 'Employee Created Successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => $e->getMessage() . 'line number' . $e->getLine() . 'file' . $e->getFile() . 'trace' . $e->getTraceAsString()
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request)
    {
        DB::beginTransaction();
        try {
            if ($request->ids) {
                // Support both employee IDs and user IDs for robustness
                $ids = collect($request->ids)->map(fn($id) => (int) $id)->filter()->values();
                $employees = Employee::query()->whereIn('id', $ids)->get();

                if ($employees->isEmpty()) {
                    // Fallback: treat incoming IDs as user IDs
                    $employees = Employee::query()->whereIn('user_id', $ids)->get();
                }

                foreach ($employees as $employee) {
                    $user = User::query()->find($employee->user_id);

                    // Soft delete related resources
                    $employee->documents()->delete();
                    $employee->bankAccounts()->delete();

                    $employee->delete();
                    $this->recordActivity($employee, 'Employee Deleted', EventTypeEnum::DELETED->value);

                    if ($user) {
                        $user->delete();
                        $this->recordActivity($user, 'User Deleted', EventTypeEnum::DELETED->value);
                    }
                }

                DB::commit();
                return response()->json([
                    'success' => true,
                    'message' => 'Employees and associated user deleted successfully'
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Employees not found'
                ], 500);
            }
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Deletion failed: ' . $e->getMessage() . 'line number ' . $e->getLine() . 'file ' . $e->getFile() . 'trace ' . $e->getTraceAsString()
            ], 500);
        }
    }

    public function getEmployeeForPrint(Request $request)
    {
        $employees = User::with('employee')->whereIn('id', $request->ids);

        if ($request->type === 'label') {
            $message = 'Employee Label Printed';
            $event = EventTypeEnum::PRINT_LABEL->value;
        } else {
            $message = 'Employee Detail Printed';
            $event = EventTypeEnum::PRINTED->value;
        }

        foreach ($employees as $employee) {
            $this->recordActivity($employee, $message, $event);
        }

        return $this->sendResponse($employees, 'Employees', 200);
    }

    /**
     * Get active employees for assignment
     */
    public function getActiveEmployees()
    {
        return $this->doDBTransaction(function () {
            return User::query()
                ->with(['employee.department', 'employee.designation'])
                ->whereHas('employee')
                ->where('is_active', 1)
                ->get()
                ->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'employee_code' => $user->employee->employee_code ?? null,
                        'department' => $user->employee->department ? [
                            'id' => $user->employee->department->id,
                            'name' => $user->employee->department->name,
                        ] : null,
                        'designation' => $user->employee->designation ? [
                            'id' => $user->employee->designation->id,
                            'name' => $user->employee->designation->name,
                        ] : null,
                        'display_name' => $user->name . ' (' . ($user->employee->employee_code ?? 'N/A') . ')',
                        'phone' => $user->employee->phone ?? null,
                    ];
                });
        }, 'Active employees retrieved successfully', 'Failed to retrieve active employees');
    }

    /**
     * Get quality control specialists
     */
    public function getQualityControlEmployees()
    {
        return $this->doDBTransaction(function () {
            return User::query()
                ->with(['employee.department', 'employee.designation'])
                ->whereHas('employee')
                ->whereHas('employee.designation', function ($query) {
                    $query->where('name', 'LIKE', '%quality%')
                        ->orWhere('name', 'LIKE', '%QC%')
                        ->orWhere('name', 'LIKE', '%inspector%')
                        ->orWhere('name', 'LIKE', '%control%');
                })
                ->orWhereHas('employee.department', function ($query) {
                    $query->where('name', 'LIKE', '%quality%')
                        ->orWhere('name', 'LIKE', '%QC%')
                        ->orWhere('name', 'LIKE', '%control%');
                })
                ->where('is_active', 1)
                ->get()
                ->map(function ($user) {
                    return [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'employee_code' => $user->employee->employee_code ?? null,
                        'department' => $user->employee->department ? [
                            'id' => $user->employee->department->id,
                            'name' => $user->employee->department->name,
                        ] : null,
                        'designation' => $user->employee->designation ? [
                            'id' => $user->employee->designation->id,
                            'name' => $user->employee->designation->name,
                        ] : null,
                        'display_name' => $user->name . ' (' . ($user->employee->employee_code ?? 'N/A') . ')',
                        'specialization' => 'Quality Control',
                        'phone' => $user->employee->phone ?? null,
                    ];
                });
        }, 'Quality control employees retrieved successfully', 'Failed to retrieve quality control employees');
    }

    /**
     * Soft delete a single employee by bound user model.
     */
    public function delete(User $user)
    {
        DB::beginTransaction();
        try {
            $employee = Employee::query()->where('user_id', $user->id)->first();

            if (!$employee) {
                return response()->json([
                    'success' => false,
                    'message' => 'Employee not found for this user'
                ], 404);
            }

            // Soft delete related resources
            $employee->documents()->delete();
            $employee->bankAccounts()->delete();

            $employee->delete();
            $user->delete();

            DB::commit();
            return response()->json([
                'success' => true,
                'message' => 'Employee and associated user soft deleted successfully'
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Deletion failed: ' . $e->getMessage() . 'line number ' . $e->getLine() . 'file ' . $e->getFile() . 'trace ' . $e->getTraceAsString()
            ], 500);
        }
    }
}
    