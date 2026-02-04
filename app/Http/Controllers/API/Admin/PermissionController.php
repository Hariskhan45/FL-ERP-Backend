<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\Permission;
use Illuminate\Http\Request;

class PermissionController extends BaseAPIController
{
    /**
     * Display a listing of permissions.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = Permission::query();

                // Filter by module
                if ($request->module) {
                    $query->where('module', $request->module);
                }

                // Filter by entity
                if ($request->entity) {
                    $query->where('entity', $request->entity);
                }

                // Filter by risk level
                if ($request->risk_level) {
                    $query->where('risk_level', $request->risk_level);
                }

                // Search
                if ($request->search) {
                    $query->where(function ($q) use ($request) {
                        $q->where('name', 'like', '%' . $request->search . '%')
                            ->orWhere('display_name', 'like', '%' . $request->search . '%')
                            ->orWhere('description', 'like', '%' . $request->search . '%');
                    });
                }

                // Filter by active
                if ($request->has('is_active')) {
                    $query->where('is_active', $request->is_active);
                }

                // Sorting
                $sortField = $request->sortField ?? 'created_at';
                $sortOrder = $request->sortOrder === 'asc' ? 'asc' : 'desc';
                $query->orderBy($sortField, $sortOrder);

                // Pagination
                $limit = $request->limit ?? 50;
                $page = $request->page ?? 1;

                $total = $query->count();
                $permissions = $query->offset(($page - 1) * $limit)
                    ->limit($limit)
                    ->get();

                return [
                    'data' => $permissions,
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit
                ];
            },
            'Permissions retrieved successfully',
            'Failed to retrieve permissions'
        );
    }

    /**
     * Store a newly created permission.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'name' => 'required|string|unique:permissions,name',
                    'display_name' => 'required|string',
                    'description' => 'nullable|string',
                    'module' => 'required|string',
                    'entity' => 'required|string',
                    'functionality' => 'required|string',
                    'icon' => 'nullable|string',
                    'requires_approval' => 'boolean',
                    'risk_level' => 'required|in:low,medium,high',
                    'is_active' => 'boolean'
                ]);

                $permission = Permission::create($validated);
                return $permission;
            },
            'Permission created successfully',
            'Failed to create permission'
        );
    }

    /**
     * Display the specified permission.
     */
    public function show(Permission $permission)
    {
        return $this->doDBTransaction(
            function () use ($permission) {
                $permission->load('policies');
                return $permission;
            },
            'Permission retrieved successfully',
            'Failed to retrieve permission'
        );
    }

    /**
     * Update the specified permission.
     */
    public function update(Request $request, Permission $permission)
    {
        return $this->doDBTransaction(
            function () use ($request, $permission) {
                $validated = $request->validate([
                    'name' => 'required|string|unique:permissions,name,' . $permission->id,
                    'display_name' => 'required|string',
                    'description' => 'nullable|string',
                    'module' => 'required|string',
                    'entity' => 'required|string',
                    'functionality' => 'required|string',
                    'icon' => 'nullable|string',
                    'requires_approval' => 'boolean',
                    'risk_level' => 'required|in:low,medium,high',
                    'is_active' => 'boolean'
                ]);

                $permission->update($validated);
                return $permission;
            },
            'Permission updated successfully',
            'Failed to update permission'
        );
    }

    /**
     * Delete the specified permission.
     */
    public function destroy(Permission $permission)
    {
        return $this->doDBTransaction(
            function () use ($permission) {
                $permission->delete();
                return ['message' => 'Permission deleted successfully'];
            },
            'Permission deleted successfully',
            'Failed to delete permission'
        );
    }
}
