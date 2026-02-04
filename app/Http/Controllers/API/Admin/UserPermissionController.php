<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\Permission;
use App\Models\Admin\Policy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserPermissionController extends BaseAPIController
{
    /**
     * Get current user's permissions from all assigned policies.
     * Returns a flat array of permission names with their highest level.
     */
    public function getMyPermissions(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $user = auth()->user();

                // Get all active policy IDs for this user
                $policyIds = DB::table('user_policy_assignments')
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->where('status', 'active')
                    ->where(function ($query) {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->whereNull('deleted_at')
                    ->pluck('policy_id');

                if ($policyIds->isEmpty()) {
                    return [
                        'permissions' => [],
                        'policies' => [],
                        'modules' => []
                    ];
                }

                // Get all permissions with their levels from these policies
                $permissions = DB::table('policy_permissions')
                    ->join('permissions', 'policy_permissions.permission_id', '=', 'permissions.id')
                    ->whereIn('policy_permissions.policy_id', $policyIds)
                    ->where('permissions.is_active', true)
                    ->select(
                        'permissions.name',
                        'permissions.module',
                        'permissions.entity',
                        'permissions.functionality',
                        'permissions.display_name',
                        'policy_permissions.level'
                    )
                    ->get();

                // Build permission map with highest level for each permission
                $levelHierarchy = ['read' => 1, 'write' => 2, 'delete' => 3, 'approve' => 4];
                $permissionMap = [];

                foreach ($permissions as $perm) {
                    $name = $perm->name;
                    $currentLevel = $levelHierarchy[$perm->level] ?? 0;

                    if (!isset($permissionMap[$name]) || $currentLevel > ($levelHierarchy[$permissionMap[$name]['level']] ?? 0)) {
                        $permissionMap[$name] = [
                            'name' => $name,
                            'module' => $perm->module,
                            'entity' => $perm->entity,
                            'functionality' => $perm->functionality,
                            'display_name' => $perm->display_name,
                            'level' => $perm->level
                        ];
                    }
                }

                // Get policy names
                $policies = Policy::whereIn('id', $policyIds)
                    ->select('id', 'name', 'slug', 'icon', 'color')
                    ->get();

                // Group permissions by module
                $modules = collect($permissionMap)->groupBy('module')->map(function ($items, $module) {
                    return [
                        'module' => $module,
                        'permissions' => $items->values()->toArray()
                    ];
                })->values();

                return [
                    'permissions' => array_values($permissionMap),
                    'policies' => $policies,
                    'modules' => $modules
                ];
            },
            'Permissions retrieved successfully',
            'Failed to retrieve permissions'
        );
    }

    /**
     * Check if current user has specific permission(s).
     */
    public function checkPermissions(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'permissions' => 'required|array',
                    'permissions.*' => 'string',
                    'require_all' => 'boolean' // true = AND, false = OR
                ]);

                $user = auth()->user();
                $requireAll = $validated['require_all'] ?? false;

                // Get user's active policy IDs
                $policyIds = DB::table('user_policy_assignments')
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->where('status', 'active')
                    ->where(function ($query) {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->whereNull('deleted_at')
                    ->pluck('policy_id');

                // Get user's permissions
                $userPermissions = DB::table('policy_permissions')
                    ->join('permissions', 'policy_permissions.permission_id', '=', 'permissions.id')
                    ->whereIn('policy_permissions.policy_id', $policyIds)
                    ->where('permissions.is_active', true)
                    ->pluck('permissions.name')
                    ->unique()
                    ->toArray();

                $results = [];
                $hasAll = true;
                $hasAny = false;

                foreach ($validated['permissions'] as $permission) {
                    $has = in_array($permission, $userPermissions);
                    $results[$permission] = $has;

                    if ($has) {
                        $hasAny = true;
                    } else {
                        $hasAll = false;
                    }
                }

                return [
                    'results' => $results,
                    'has_all' => $hasAll,
                    'has_any' => $hasAny,
                    'authorized' => $requireAll ? $hasAll : $hasAny
                ];
            },
            'Permission check completed',
            'Failed to check permissions'
        );
    }

    /**
     * Get permission level for a specific permission.
     */
    public function getPermissionLevel(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'permission' => 'required|string'
                ]);

                $user = auth()->user();

                // Get user's active policy IDs
                $policyIds = DB::table('user_policy_assignments')
                    ->where('user_id', $user->id)
                    ->where('is_active', true)
                    ->where('status', 'active')
                    ->where(function ($query) {
                        $query->whereNull('expires_at')
                            ->orWhere('expires_at', '>', now());
                    })
                    ->whereNull('deleted_at')
                    ->pluck('policy_id');

                // Get highest level for this permission
                $levelHierarchy = ['read' => 1, 'write' => 2, 'delete' => 3, 'approve' => 4];

                $levels = DB::table('policy_permissions')
                    ->join('permissions', 'policy_permissions.permission_id', '=', 'permissions.id')
                    ->whereIn('policy_permissions.policy_id', $policyIds)
                    ->where('permissions.name', $validated['permission'])
                    ->where('permissions.is_active', true)
                    ->pluck('policy_permissions.level');

                $highestLevel = null;
                $highestValue = 0;

                foreach ($levels as $level) {
                    $value = $levelHierarchy[$level] ?? 0;
                    if ($value > $highestValue) {
                        $highestValue = $value;
                        $highestLevel = $level;
                    }
                }

                return [
                    'permission' => $validated['permission'],
                    'level' => $highestLevel,
                    'can_read' => $highestValue >= 1,
                    'can_write' => $highestValue >= 2,
                    'can_delete' => $highestValue >= 3,
                    'can_approve' => $highestValue >= 4
                ];
            },
            'Permission level retrieved',
            'Failed to retrieve permission level'
        );
    }
}