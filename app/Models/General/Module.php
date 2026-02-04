<?php

namespace App\Models\General;

use App\Models\OldPermission;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Module extends Model
{
    use HasFactory, SoftDeletes;

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function ($module) {
            $module->slug = Str::slug($module->name, '-') . '-' . now()->timestamp;
        });

        static::updating(function ($module) {
            if ($module->isDirty('name')) {
                $module->slug = Str::slug($module->name, '-') . '-' . now()->timestamp;
            }
        });
    }

    protected $guarded = [];

    public function menus()
    {
        return $this->hasMany(Menu::class);
    }

    public function parent()
    {
        return $this->belongsTo(Module::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Module::class, 'parent_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function oldPermissions()
    {
        return $this->hasMany(OldPermission::class);
    }
}
