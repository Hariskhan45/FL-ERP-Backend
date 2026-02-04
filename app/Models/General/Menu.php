<?php

namespace App\Models\General;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Menu extends Model
{
    use HasFactory, SoftDeletes;

    protected static function boot(): void
    {
        parent::boot();

//        static::creating(function ($module) {
//            $module->slug = Str::slug($module->name, '-') . '-' . now()->timestamp;
//        });
//
//        static::updating(function ($module) {
//            if ($module->isDirty('name')) {
//                $module->slug = Str::slug($module->name, '-') . '-' . now()->timestamp;
//            }
//        });
    }

    protected $guarded = [];

    public function parent()
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Menu::class, 'parent_id');
    }

    public function plugin()
    {
        return $this->belongsTo(Plugin::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function actions()
    {
        return $this->hasMany(MenuAction::class);
    }

//    public function oldPermissions()
//    {
//        return $this->hasMany(OldPermission::class);
//    }
}
