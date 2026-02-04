<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\General\Menu;
use App\Models\General\MenuAction;
use App\Models\General\Module;
use App\Models\General\Plugin;
use App\Models\General\PluginCategory;
use App\Models\HRM\Employee;
use App\Models\HRM\Permission;
use App\Models\OldPermission;
use App\Models\Workspace\CompanyPlugin;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class PermissionController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(OldPermission $permission)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(OldPermission $permission)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, OldPermission $permission)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(OldPermission $permission)
    {
        //
    }

    public function updateUserPermission(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $user = Employee::query()->find($request->employee_id)->user;
            $permissions = collect($request->permissions);
            $userPermissions = $user->permissions;
            $permissionIds = $userPermissions->pluck('permission_id');
            $user->permissions()->delete();
            foreach ($permissions as $permission) {
                $permissionName = Str::slug($permission['plugin_category']) . '.' . Str::slug($permission['plugin']) . '.' . Str::slug($permission['menu']) . '.' . Str::slug($permission['action']);
                if (!$user->can($permissionName)) {
                    $user->givePermissionTo($permissionName);
                }
            }
        }, 'Permissions updated successfully.', 'Failed to update permissions.');
    }

    public function getPermissionsByUserId($userId)
    {
        $modules = Module::with(['children' => function ($query) use ($userId) {
            $query->with('children'); // Recursive child modules
        }, 'menus' => function ($query) use ($userId) {
            $query->active()->whereNull('parent_id')
                ->with(['children' => function ($query) use ($userId) {
                    $query->with('children'); // Recursive child menus
                }, 'permissions' => function ($query) use ($userId) {
                    $query->where('user_id', $userId); // Filter permissions for the user
                }, 'pageSection' => function ($query) use ($userId) {
                    $query->active()->with(['permissions' => function ($query) use ($userId) {
                        $query->where('user_id', $userId);
                    }]);
                }]);
        }, 'permissions' => function ($query) use ($userId) {
            $query->where('user_id', $userId); // Filter permissions for the user on modules
        }])->whereNull('parent_id')->active()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Permissions fetched successfully',
            'data' => $modules
        ]);
    }

    public function getPermission(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $user = null;
            $role = null;

            // Check the permission type and fetch the user or role accordingly
            if ($request->permission_type === 'employee') {
                $employee = Employee::query()->find($request->employee_id);
                $user = $employee->user;
            } elseif ($request->permission_type === 'role') {
                $role = Role::query()->find($request->role_id);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid permission type'
                ], 400);
            }
            $permissionsTable = [];
            $companyPluginIds = CompanyPlugin::query()
                ->where([
                    'company_id' => $user->registeredCompany->id,
                    'branch_id' => $user->registeredBranch->id,
                ])
                ->pluck('id');
            $pluginCategories = PluginCategory::query()
                ->whereIn('id', $companyPluginIds)
                ->with('plugins.menus.actions')
                ->get();
            foreach ($pluginCategories as $category) {
                foreach ($category->plugins as $plugin) {
                    foreach ($plugin->menus as $menu) {
                        foreach ($menu->actions as $action) {
                            $row = [
                                'plugin_category_id' => $category->id,
                                'plugin_category' => $category->name,
                                'plugin_id' => $plugin->id,
                                'plugin' => $plugin->name,
                                'menu_id' => $menu->id,
                                'menu' => $menu->name,
                                'action' => $action->name,
                            ];
                            $row['permission_type'] = $request->permission_type;
                            // Check permission for user or role
                            $permissionName = Str::slug($category->name) . '.' . Str::slug($plugin->name) . '.' . Str::slug($menu->name) . '.' . Str::slug($action->name);
                            $permission = Permission::query()->where('name', $permissionName)->first();
                            if (!$permission) {
                                dd($permission, $permissionName, $category->name, $plugin->name, $menu->name, $action->name);
                            }
                            $row['permission_id'] = $permission->id;
                            if ($user) {
                                $row['has_permission'] = $user->can($permissionName);
                                $row['user_id'] = $user->id;
                            } elseif ($role) {
                                $row['has_permission'] = $role->hasPermissionTo($permissionName);
                                $row['role_id'] = $role->id;
                            }

                            // Add the row to the permissions table
                            $permissionsTable[] = $row;
                        }
                    }
                }
            }
            return $permissionsTable;
        }, 'Permissions fetched successfully.', 'Failed to fetch permissions.');
    }

    public function getRoles()
    {
        return $this->doDBTransaction(function () {
            return Role::all();
        }, 'Roles fetched successfully.', 'Failed to fetch roles.');
    }

    public function getPluginCategories()
    {
        return $this->doDBTransaction(function () {
            $user = auth()->user();
            if (!$user->roles->contains('name', 'Super Admin')) {
                if ($user->roles->contains('name', 'Admin')) {
                    $plugins = $user->registeredCompany->plugins;
                } else {
                    $plugins = $user->registeredBranch->plugins;
                }
                $pluginCategories = PluginCategory::query()->whereIn('plugin_id', $plugins->pluck('plugin_type_id'))->get();
            } else {
                $pluginCategories = PluginCategory::all();
            }
            return $pluginCategories;
        }, 'Plugin categories fetched successfully.', 'Failed to fetch plugin categories.');
    }

    public function getPlugins(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $user = auth()->user();
            if (!$user->roles->contains('name', 'Super Admin')) {
                if ($user->roles->contains('name', 'Admin')) {
                    $plugins = $user->registeredCompany->plugins;
                } else {
                    $plugins = $user->registeredBranch->plugins;
                }
                $plugins = $plugins->where('plugin_type_id', $request->plugin_category_id);
            } else {
                $plugins = Plugin::query()->where('plugin_type_id', $request->plugin_category_id)->get();
            }
            return $plugins;
        }, 'Plugins fetched successfully.', 'Failed to fetch plugins.');
    }

    public function getMenus(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return Menu::query()->where('plugin_id', $request->plugin_id)
                ->whereNotNull('route')
                ->get();
        }, 'Menus fetched successfully.', 'Failed to fetch menus.');
    }

    public function getMenuActions(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return MenuAction::query()
                ->where('plugin_category_id', $request->plugin_category_id)
                ->where('plugin_id', $request->plugin_id)
                ->where('menu_id', $request->menu_id)
                ->get();
        }, 'Menu actions fetched successfully.', 'Failed to fetch menu actions.');
    }
}
