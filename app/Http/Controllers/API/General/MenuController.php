<?php

namespace App\Http\Controllers\API\General;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\General\Menu;
use App\Models\General\MenuAction;
use App\Models\General\Module;
use App\Models\General\Plugin;
use App\Models\General\PluginCategory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class MenuController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $userId = auth()->id(); // Example to get the current user ID

        $modules = Module::with(['children' => function ($query) use ($userId) {
            $query->with('children'); // Recursive child modules
        }, 'menus' => function ($query) use ($userId) {
            $query->active()->whereNull('parent_id')
                ->with(['children' => function ($query) use ($userId) {
                    $query->with('children'); // Recursive child menus
                }, 'oldPermissions' => function ($query) use ($userId) {
                    $query->where('user_id', $userId); // Filter permissions for the user
                }, 'pageSection' => function ($query) use ($userId) {
                    $query->active()->with(['oldPermissions' => function ($query) use ($userId) {
                        $query->where('user_id', $userId);
                    }]);
                }]);
        }, 'oldPermissions' => function ($query) use ($userId) {
            $query->where('user_id', $userId); // Filter permissions for the user on modules
        }])->whereNull('parent_id')->active()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Modules and menus fetched successfully',
            'data' => $modules
        ]);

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
    public function show(Menu $menu)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Menu $menu)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Menu $menu)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Menu $menu)
    {
        //
    }

//    public function getMenus(Request $request)
//    {
//        // Fetch top-level menus with their actions and children in a single query
//        if(isset($request->plugin_id)) {
//            $menus = Menu::query()->where('plugin_id', $request->plugin_id)
//                ->whereNull('parent_id')
//                ->with(['plugin', 'children.children', 'actions.pluginCategory', 'actions.plugin'])
//                ->get();
//        } elseif(isset($request->route)) {
//            $routeSegments = explode('/', $request->route);
//            if(count($routeSegments) < 3) {
//                return response()->json([
//                    'success' => false,
//                    'message' => 'Invalid route provided'
//                ]);
//            }
//            $pluginName = trim(ucwords(str_replace(['-', '_'], ' ', $routeSegments[2])));
//            $pluginDetail = Plugin::query()->where('name', $pluginName)->first();
//            if(!$pluginDetail) {
//                return response()->json([
//                    'success' => false,
//                    'message' => 'Plugin not found or incorrect route'
//                ]);
//            }
//            $menus = Menu::query()->where('plugin_id', $pluginDetail->id)
//                ->whereNull('parent_id')
//                ->with(['plugin', 'children.children', 'actions.pluginCategory', 'actions.plugin'])
//                ->get();
//        } else {
//            return response()->json([
//                'success' => false,
//                'message' => 'Invalid request'
//            ]);
//        }
//
//        // Filter menus based on user permissions
//        $allowedMenus = $this->filterMenusBasedOnPermissions($menus);
//
//        return response()->json([
//            'success' => true,
//            'message' => 'Menus fetched successfully',
//            'data' => $this->buildHierarchy($allowedMenus)
//        ]);
//    }

    public function getMenus()
    {
        return $this->doDBTransaction(function () {
            $menus = Menu::query()
                ->whereNull('parent_id')
                ->with(['plugin', 'children.children', 'actions.plugin'])
                ->where('is_active', 1)
                ->orderBy('order', 'asc')
                ->get();

            // Filter menus based on user permissions
            $allowedMenus = $this->filterMenusBasedOnPermissions($menus);

            // Group menus by plugin
            $groupedMenus = $allowedMenus->groupBy('plugin_id');

            return $this->buildPluginHierarchy($groupedMenus);
        }, 'Menus fetched successfully.', 'Failed to fetch menus.');
    }

    public function buildPluginHierarchy($groupedMenus)
    {
        return $groupedMenus->map(function ($menus, $pluginId) {
            $plugin = Plugin::find($pluginId);
            return [
                'plugin_id' => $pluginId,
                'plugin_name' => $plugin->name,
                'icon' => $plugin->icon,
                'menus' => $this->buildMenuHierarchy($menus)
            ];
        })->values();
    }

    public function buildMenuHierarchy(Collection $menus)
    {
        return $menus->map(function ($menu) {
            return [
                'id' => $menu->id,
                'name' => $menu->name,
                'plugin_id' => $menu->plugin_id,
                'translation_key' => $menu->translation_key,
                'is_active' => $menu->is_active,
                'route' => $menu->route,
                'children' => $this->buildMenuHierarchy($menu->children),
                'actions' => $menu->actions->map(function ($action) {
                    return [
                        'id' => $action->id,
                        'name' => $action->name,
                    ];
                })
            ];
        });
    }

    public function filterMenusBasedOnPermissions(Collection $menus)
    {
        $user = Auth::user();
        $filteredMenus = new Collection();

        foreach ($menus as $menu) {
            $actions = $menu->actions instanceof Collection ? $menu->actions : collect($menu->actions);
            $filteredActions = $actions->filter(function ($action) use ($user) {
                $permissionName = Str::slug($action->pluginCategory->name) . '.' . Str::slug($action->plugin->name) . '.' . Str::slug($action->menu->name) . '.' . $action->name;
                return $user->hasPermissionTo($permissionName);
            });

            // Check if the menu has allowed actions
            $hasAllowedActions = $filteredActions->isNotEmpty();

            // Check if the menu has allowed children
            $filteredChildren = $this->filterMenusBasedOnPermissions($menu->children);
            $hasAllowedChildren = $filteredChildren->isNotEmpty();

            // Add allowed actions and children back to the menu
            if ($hasAllowedActions || $hasAllowedChildren) {
                $menu->actions = $filteredActions;
                $menu->children = $filteredChildren;
                $filteredMenus->push($menu);
            }
        }

        return $filteredMenus;
    }

    public function addNewMenus(Request $request)
    {
        // Validate request
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'translation_key' => 'nullable|string|max:255',
            'is_active' => 'required|boolean',
            'route' => 'nullable|string|max:255',
            'plugin_id' => 'required|integer|exists:plugins,id',
            'plugin_category_id' => 'required|integer|exists:plugin_categories,id',
            'parent_id' => 'nullable|integer|exists:menus,id',
            'actions' => 'nullable|array',
            'actions.*' => 'string',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        // Get the current user
        $createdBy = User::query()->where('email', 'suhaibzia786@gmail.com')->first();
        $users = User::query()->whereIn('id', $request->user_ids)->get();
        // Add the menu with permissions
        $this->addMenuWithPermissions($request->all(), $request->plugin_id, $request->plugin_category_id, $createdBy, $users);

        Artisan::call('permission:cache-reset');
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        return response()->json(['message' => 'Menu and permissions created successfully'], 201);
    }

    /**
     * Function to add menu and permissions
     *
     * @param array $menuData
     * @param int $pluginId
     * @param int $pluginCategoryId
     * @param int $createdBy
     */
    private function addMenuWithPermissions(array $menuData, $pluginId, $pluginCategoryId, $createdBy, $users)
    {
        $menu = new Menu([
            'name' => $menuData['name'],
            'slug' => Str::slug($menuData['name']) . '-' . now()->timestamp . '-' . rand(1000, 9999),
            'translation_key' => $menuData['translation_key'] ?? null,
            'is_active' => $menuData['is_active'] ?? true,
            'route' => $menuData['route'] ?? null,
            'plugin_id' => $pluginId,
            'parent_id' => $menuData['parent_id'] ?? null, // Handle submenus by setting parent ID
            'created_by' => $createdBy->id,
            'updated_by' => $createdBy->id,
        ]);

        $menu->save();

        // 2. Add Menu Actions (Permissions)
        foreach ($menuData['actions'] as $action) {
            // Add the action in MenuAction table
            $action = $menu->actions()->create([
                'name' => $action,
                'plugin_id' => $pluginId,
                'plugin_category_id' => $pluginCategoryId,
            ]);

            // 3. Create permission in Spatie Permission table
            $permissionName = Str::slug($action->pluginCategory->name) . '.' . Str::slug($action->plugin->name) . '.' . Str::slug($action->menu->name) . '.' . Str::slug($action->name);
            Permission::query()->create([
                'name' => $permissionName,
                'plugin_category_id' => $pluginCategoryId,
                'plugin_id' => $pluginId,
                'menu_id' => $menu->id,
                'menu_action_id' => $action->id,
                'guard_name' => 'web',
            ]);

            $users->each(function ($user) use ($permissionName) {
                $roles = $user->roles;
                foreach ($roles as $role) {
                    $role->givePermissionTo($permissionName);
                }
            });
        }
    }
}
