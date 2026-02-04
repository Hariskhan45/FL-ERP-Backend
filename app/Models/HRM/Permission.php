<?php

namespace App\Models\HRM;

use App\Models\General\Menu;
use App\Models\General\MenuAction;
use App\Models\General\Plugin;
use App\Models\General\PluginCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Permission as SpatiePermission;

class Permission extends SpatiePermission
{
    use HasFactory;

    protected $guarded = [];

    protected $with = ['menuAction', 'menu', 'plugin', 'pluginCategory'];

    public function menuAction()
    {
        return $this->belongsTo(MenuAction::class);
    }

    public function menu()
    {
        return $this->belongsTo(Menu::class);
    }

    public function plugin()
    {
        return $this->belongsTo(Plugin::class);
    }

    public function pluginCategory()
    {
        return $this->belongsTo(PluginCategory::class);
    }
}
