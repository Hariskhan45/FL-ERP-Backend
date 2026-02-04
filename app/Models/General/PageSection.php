<?php

namespace App\Models\General;

use App\Models\OldPermission;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class PageSection extends Model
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

    public function module()
    {
        return $this->belongsTo(Module::class);
    }

    public function menu()
    {
        return $this->belongsTo(Menu::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function permissions()
    {
        return $this->hasMany(OldPermission::class);
    }


}
