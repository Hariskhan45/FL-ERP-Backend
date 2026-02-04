<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\Policy;
use App\Models\Admin\Permission;
use App\Models\Admin\PolicyPermission;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PolicyController extends BaseAPIController
{
    /**
     * Display a listing of policies.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = Policy::query()
                    ->where('company_id', auth()->user()->company_id);

                // Filter by branch
                if ($request->branch_id) {
                    $query->where(function ($q) use ($request) {
                        $q->where('branch_id', $request->branch_id)
                            ->orWhereNull('branch_id');
                    });
                }

                // Search by name or description
                if ($request->search) {
                    $query->where(function ($q) use ($request) {
                        $q->where('name', 'like', '%' . $request->search . '%')
                            ->orWhere('description', 'like', '%' . $request->search . '%');
                    });
                }

                // Filter by status
                if ($request->has('is_active')) {
                    $query->where('is_active', $request->is_active);
                }

                // Filter by default
                if ($request->has('is_default')) {
                    $query->where('is_default', $request->is_default);
                }

                // Sorting
                $sortField = $request->sortField ?? 'created_at';
                $sortOrder = $request->sortOrder === 'asc' ? 'asc' : 'desc';
                $query->orderBy($sortField, $sortOrder);

                // Pagination
                $limit = $request->limit ?? 10;
                $page = $request->page ?? 1;

                $total = $query->count();
                $policies = $query->offset(($page - 1) * $limit)
                    ->limit($limit)
                    ->get();

                return [
                    'data' => $policies,
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit
                ];
            },
            'Policies retrieved successfully',
            'Failed to retrieve policies'
        );
    }

    /**
     * Store a newly created policy.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'name' => 'required|string|max:255',
                    'description' => 'nullable|string',
                    'is_active' => 'boolean',
                    'is_default' => 'boolean',
                    'can_expire' => 'boolean',
                    'max_expiry_days' => 'nullable|integer|min:1',
                    'auto_renew' => 'boolean',
                    'icon' => 'nullable|string',
                    'color' => 'nullable|string',
                    'priority' => 'nullable|integer',
                    'permissions' => 'nullable|array',
                    'permissions.*' => 'integer'
                ]);

                // Create slug
                $validated['slug'] = Str::slug($validated['name']);
                $validated['company_id'] = auth()->user()->company_id;
                $validated['branch_id'] = $request->branch_id ?? auth()->user()->branch_id;
                $validated['created_by'] = auth()->id();
                $validated['updated_by'] = auth()->id();

                $policy = Policy::create($validated);

                // Attach permissions if provided
                if (!empty($validated['permissions'])) {
                    $policy->permissions()->sync($validated['permissions']);
                    $policy->update(['permissions_count' => count($validated['permissions'])]);
                }

                $policy->load('permissions', 'createdBy', 'updatedBy');
                return $policy;
            },
            'Policy created successfully',
            'Failed to create policy'
        );
    }

    /**
     * Display the specified policy with full details.
     */
    public function show(Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($policy) {
                $policy->load('permissions', 'assignments.user', 'createdBy', 'updatedBy');
                
                // Get assignment stats
                $stats = [
                    'total_assignments' => $policy->assignments()->count(),
                    'active_assignments' => $policy->assignments()->where('status', 'active')->count(),
                    'expired_assignments' => $policy->assignments()->where('status', 'expired')->count(),
                    'expiring_soon' => $policy->assignments()
                        ->where('expires_at', '>', now())
                        ->where('expires_at', '<=', now()->addDays(7))
                        ->count()
                ];

                return [
                    'policy' => $policy,
                    'stats' => $stats
                ];
            },
            'Policy retrieved successfully',
            'Failed to retrieve policy'
        );
    }

    /**
     * Update the specified policy.
     */
    public function update(Request $request, Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($request, $policy) {
                $validated = $request->validate([
                    'name' => 'required|string|max:255',
                    'description' => 'nullable|string',
                    'is_active' => 'boolean',
                    'is_default' => 'boolean',
                    'can_expire' => 'boolean',
                    'max_expiry_days' => 'nullable|integer|min:1',
                    'auto_renew' => 'boolean',
                    'icon' => 'nullable|string',
                    'color' => 'nullable|string',
                    'priority' => 'nullable|integer'
                ]);

                // Update slug if name changed
                if ($validated['name'] !== $policy->name) {
                    $validated['slug'] = Str::slug($validated['name']);
                }

                $validated['updated_by'] = auth()->id();
                $policy->update($validated);

                $policy->load('permissions', 'createdBy', 'updatedBy');
                return $policy;
            },
            'Policy updated successfully',
            'Failed to update policy'
        );
    }

    /**
     * Toggle policy active status.
     */
    public function toggleStatus(Request $request, Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($request, $policy) {
                $policy->update([
                    'is_active' => $request->is_active ?? !$policy->is_active,
                    'updated_by' => auth()->id()
                ]);

                return $policy;
            },
            'Policy status updated successfully',
            'Failed to update policy status'
        );
    }

    /**
     * Toggle policy default status.
     */
    public function toggleDefault(Request $request, Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($request, $policy) {
                // If making this default, unset others
                if ($request->is_default) {
                    Policy::where('company_id', $policy->company_id)
                        ->where('id', '!=', $policy->id)
                        ->update(['is_default' => false]);
                }

                $policy->update([
                    'is_default' => $request->is_default ?? !$policy->is_default,
                    'updated_by' => auth()->id()
                ]);

                return $policy;
            },
            'Policy default status updated successfully',
            'Failed to update policy default status'
        );
    }

    /**
     * Delete the specified policy.
     */
    public function destroy(Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($policy) {
                // Prevent deletion of system policies
                if ($policy->is_system) {
                    return $this->sendError('Cannot delete system policies', [], 422);
                }

                $policy->delete();
                return ['message' => 'Policy deleted successfully'];
            },
            'Policy deleted successfully',
            'Failed to delete policy'
        );
    }

    /**
     * Get all permissions for a policy.
     */
    public function getPermissions(Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($policy) {
                $permissions = $policy->permissions()->with('policies')->get();
                
                // Group by module
                $grouped = $permissions->groupBy('module')->map(function ($items) {
                    return [
                        'module' => $items->first()->module,
                        'count' => $items->count(),
                        'permissions' => $items->values()
                    ];
                });

                return [
                    'permissions' => $permissions,
                    'grouped' => $grouped,
                    'total' => $permissions->count()
                ];
            },
            'Permissions retrieved successfully',
            'Failed to retrieve permissions'
        );
    }

    /**
     * Add permission to policy.
     */
    public function addPermission(Request $request, Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($request, $policy) {
                $validated = $request->validate([
                    'permission_id' => 'required|exists:permissions,id',
                    'level' => 'nullable|in:read,write,delete,approve'
                ]);

                // Check if already added
                $exists = $policy->permissions()
                    ->where('permission_id', $validated['permission_id'])
                    ->exists();

                if ($exists) {
                    return $this->sendError('Permission already added to this policy', [], 422);
                }

                $policy->permissions()->attach(
                    $validated['permission_id'],
                    ['level' => $validated['level'] ?? 'read']
                );

                // Update count
                $policy->update(['permissions_count' => $policy->permissions()->count()]);

                return [
                    'message' => 'Permission added successfully',
                    'policy' => $policy->load('permissions')
                ];
            },
            'Permission added successfully',
            'Failed to add permission'
        );
    }

    /**
     * Remove permission from policy.
     */
    public function removePermission(Policy $policy, Permission $permission)
    {
        return $this->doDBTransaction(
            function () use ($policy, $permission) {
                $policy->permissions()->detach($permission->id);
                $policy->update(['permissions_count' => $policy->permissions()->count()]);

                return [
                    'message' => 'Permission removed successfully',
                    'policy' => $policy->load('permissions')
                ];
            },
            'Permission removed successfully',
            'Failed to remove permission'
        );
    }

    /**
     * Bulk sync permissions for policy.
     */
    public function syncPermissions(Request $request, Policy $policy)
    {
        return $this->doDBTransaction(
            function () use ($request, $policy) {
                $validated = $request->validate([
                    'permissions' => 'required|array',
                    'permissions.*.id' => 'required|integer',
                    'permissions.*.level' => 'nullable|in:read,write,delete,approve'
                ]);

                $syncData = [];
                foreach ($validated['permissions'] as $perm) {
                    $syncData[$perm['id']] = ['level' => $perm['level'] ?? 'read'];
                }

                $policy->permissions()->sync($syncData);
                $policy->update(['permissions_count' => count($syncData)]);

                return [
                    'message' => 'Permissions synced successfully',
                    'policy' => $policy->load('permissions')
                ];
            },
            'Permissions synced successfully',
            'Failed to sync permissions'
        );
    }
}
