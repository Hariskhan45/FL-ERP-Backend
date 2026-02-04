<?php

namespace App\Models;

use App\Enums\PermissionTypeEnum;
use App\Models\General\Menu;
use App\Models\General\Module;
use App\Models\General\PageSection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class OldPermission extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'permission_type' => PermissionTypeEnum::class,
    ];

    public function user()
    {
        return $this->belongsToMany(User::class);
    }

    public function pageSection()
    {
        return $this->belongsTo(PageSection::class)->with('module', 'menu');
    }

    public function menu()
    {
        return $this->belongsTo(Menu::class)->with('module', 'parent');
    }

    public function module()
    {
        return $this->belongsTo(Module::class)->with('parent');
    }
}
