<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\Department;
use Illuminate\Http\Request;

class DepartmentController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Department::query()->active()->get();
        }, 'Departments retrieved successfully.', 'Departments retrieval failed.');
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
            $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
                'parent_id' => 'nullable|exists:departments,id',
                'is_active' => 'boolean'
            ]);

            $data = $request->all();
            $data['is_active'] = $request->get('is_active', true) ? 1 : 0;
            if ($request->get('parent_id') == 0) {
                $data['parent_id'] = null;
            }
            return Department::query()->create($data);
        }, 'Department created successfully.', 'Department creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Department $department)
    {
        $department->load(['parentDepartment', 'designations']);
        
        return response()->json([
            'success' => true,
            'data' => [
                'id' => $department->id,
                'name' => $department->name ?? 'N/A',
                'description' => $department->description ?? 'N/A',
                'is_active' => (bool)$department->is_active,
                'parent_id' => $department->parent_id,
                'parent_department' => $department->parentDepartment ? [
                    'id' => $department->parentDepartment->id,
                    'name' => $department->parentDepartment->name
                ] : null,
                'created_at' => $department->created_at ? $department->created_at->toDateTimeString() : null,
                'updated_at' => $department->updated_at ? $department->updated_at->toDateTimeString() : null,
                'designations' => $department->designations->map(function($designation) {
                    return [
                        'id' => $designation->id,
                        'name' => $designation->name,
                        'is_active' => (bool)$designation->is_active
                    ];
                })
            ]
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Department $department)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Department $department)
    {
        return $this->doDBTransaction(function () use ($request, $department) {
            $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'nullable|string',
                'parent_id' => 'nullable|exists:departments,id',
                'is_active' => 'boolean'
            ]);

            $data = $request->all();
            $data['is_active'] = $request->get('is_active', true) ? 1 : 0;
            if ($request->get('parent_id') == 0) {
                $data['parent_id'] = null;
            }

            // Prevent self-referencing as parent
            if ($data['parent_id'] == $department->id) {
                $data['parent_id'] = $department->parent_id;
            }

            $department->update($data);
            return $department;
        }, 'Department updated successfully.', 'Department update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Department $department)
    {
        return $this->doDBTransaction(function () use ($department) {
            if ($department->delete()) {
                $designations = $department->designations();

                if ($designations) {
                    foreach ($designations as $designation) {
                        $designation->delete();
                    }
                }
            }
        }, 'Department deleted successfully.', 'Department deletion failed.');
    }
}
