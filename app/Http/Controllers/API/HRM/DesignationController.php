<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\Designation;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class DesignationController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Designation::all();
        }, 'Designations retrieved successfully.', 'Designations retrieval failed.');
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
            $user = auth()->user();
            $data = $request->all();
            $data['is_active'] = $request->get('is_active') ? 1 : 0;
            $designation = Designation::query()->create($data);
            Role::query()->create([
                'company_id' => $user->company_id,
                'branch_id' => $user->branch_id,
                'name' => $designation->name,
                'department_id' => $designation->id
            ]);
            return $designation;
        }, 'Designation created successfully.', 'Designation creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Designation $designation)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Designation $designation)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Designation $designation)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Designation $designation)
    {
        return $this->doDBTransaction(function () use ($designation) {
            $designation->delete();
        }, 'Designation deleted successfully.', 'Designation deletion failed.');
    }

    public function getDesignationsByDepartment($departmentId)
    {
        return $this->doDBTransaction(function () use ($departmentId) {
            return Designation::query()->active()->byDepartment($departmentId)->get();
        }, 'Designations retrieved successfully.', 'Designations retrieval failed.');
    }
}
