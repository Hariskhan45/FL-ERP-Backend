<?php

namespace App\Http\Controllers\API\General;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\General\Plugin;
use App\Models\User;
use App\Models\UserFavouritePlugin;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PluginController extends BaseAPIController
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
    public function show(Plugin $plugin)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Plugin $plugin)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Plugin $plugin)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Plugin $plugin)
    {
        //
    }

    public function getPermittedPlugins(User $user)
    {
        return $this->doDBTransaction(function () use ($user) {
            $permittedPlugins = [];

            // Eager load necessary relationships without menus and actions initially
            $plugins = $user->registeredBranch->plugins()->get();

            // Preload user permissions
            $userPermissions = $user->getAllPermissions()->pluck('name')->toArray();

            foreach ($plugins as $plugin) {
                // Lazy load menus and actions when required
                $menus = $plugin->menus()->whereNull('parent_id')->with(['children.children', 'actions.pluginCategory', 'actions.plugin'])->get();
                $allowedMenus = $this->filterMenusBasedOnPermissions($menus, $userPermissions);

                if ($allowedMenus->isNotEmpty()) {
                    $plugin->is_favourite = UserFavouritePlugin::query()->where('user_id', $user->id)
                        ->where('plugin_id', $plugin->id)
                        ->exists();

                    // Organize plugins by category
                    $permittedPlugins[$plugin->plugin->pluginCategory->name][] = $plugin;
                }
            }
            return $permittedPlugins;
        }, 'Permitted plugins retrieved successfully.', 'Failed to retrieve permitted plugins.');
    }

    public function filterMenusBasedOnPermissions(Collection $menus, array $userPermissions)
    {
        $filteredMenus = collect();
        foreach ($menus as $menu) {
            $filteredActions = $menu->actions->filter(function ($action) use ($userPermissions) {
                $permissionName = $this->generatePermissionName($action);
                return in_array($permissionName, $userPermissions);
            });

            $filteredChildren = $this->filterMenusBasedOnPermissions($menu->children, $userPermissions);

            if ($filteredActions->isNotEmpty() || $filteredChildren->isNotEmpty()) {
                $menu->actions = $filteredActions;
                $menu->children = $filteredChildren;
                $filteredMenus->push($menu);
            }
        }

        return $filteredMenus;
    }

    protected function generatePermissionName($action)
    {
        return Str::slug($action->pluginCategory->name) . '.' .
            Str::slug($action->plugin->name) . '.' .
            Str::slug($action->menu->name) . '.' .
            $action->name;
    }
}
