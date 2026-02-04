<?php

namespace App\Models\Workspace;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SystemConfigurationProfileSetting extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'system_configuration_profile_settings';

    /**
     * Relationships
     */
    public function profile()
    {
        return $this->belongsTo(SystemConfigurationProfile::class, 'system_configuration_profile_id');
    }

    /**
     * Scopes
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    public function scopeByKey($query, $key)
    {
        return $query->where('key', $key);
    }
}
