<?php

namespace App\Models\Workspace;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SystemConfigurationProfile extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Boot the model - override branch scope since this is company-level config
     */
    protected static function boot()
    {
        parent::boot();

        // Remove the branch global scope - configurations are company-level
        static::addGlobalScope('branch', function ($query) {
            // Don't filter by branch for configuration profiles
        });

        // Override the creating event to prevent setting branch_id
        static::creating(function ($model) {
            $user = auth()->user();
            $model->created_by = $user->id;
            $model->updated_by = $user->id;
            $model->company_id = $user->company_id;
            // Don't set branch_id - configuration profiles are company-wide
        });

        // Override the updating event to prevent setting branch_id
        static::updating(function ($model) {
            $user = auth()->user();
            $model->updated_by = $user->id;
            $model->company_id = $user->company_id;
            // Don't set branch_id - configuration profiles are company-wide
        });

        // Override the saving event to prevent setting branch_id
        static::saving(function ($model) {
            $user = auth()->user();
            $model->company_id = $user->company_id;
            // Don't set branch_id - configuration profiles are company-wide
        });
    }

    /**
     * Relationships
     */
    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function branches()
    {
        return $this->belongsToMany(
            CompanyBranch::class,
            'branch_configuration_profile',
            'configuration_profile_id',
            'branch_id'
        )->withTimestamps();
    }

    public function settings()
    {
        return $this->hasMany(SystemConfigurationProfileSetting::class, 'system_configuration_profile_id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by', 'id');
    }

    /**
     * Scopes
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByCompany($query, $companyId)
    {
        return $query->where('company_id', $companyId);
    }

    /**
     * Helper Methods
     */
    
    /**
     * Get a setting value by key
     */
    public function getSetting($key, $default = null)
    {
        $setting = $this->settings()->where('key', $key)->first();
        
        if (!$setting) {
            return $default;
        }

        // Cast value based on type
        return $this->castValue($setting->value, $setting->type);
    }

    /**
     * Get all settings grouped by category
     */
    public function getSettingsByCategory($category = null)
    {
        $query = $this->settings();

        if ($category) {
            $query->where('category', $category);
        }

        return $query->get()->groupBy('category')->map(function ($items) {
            return $items->mapWithKeys(function ($item) {
                return [
                    $item->key => $this->castValue($item->value, $item->type)
                ];
            })->toArray();
        })->toArray();
    }

    /**
     * Set a setting value
     */
    public function setSetting($key, $value, $category, $type = 'string', $description = null)
    {
        return $this->settings()->updateOrCreate(
            [
                'key' => $key,
            ],
            [
                'value' => is_array($value) || is_object($value) ? json_encode($value) : $value,
                'category' => $category,
                'type' => $type,
                'description' => $description,
            ]
        );
    }

    /**
     * Delete a setting by key
     */
    public function deleteSetting($key)
    {
        return $this->settings()->where('key', $key)->delete();
    }

    /**
     * Cast value based on type
     */
    private function castValue($value, $type)
    {
        if (is_null($value)) {
            return null;
        }

        return match ($type) {
            'integer' => (int) $value,
            'boolean' => (bool) $value,
            'decimal' => (float) $value,
            'json', 'array' => is_string($value) ? json_decode($value, true) : $value,
            default => $value,
        };
    }

    /**
     * Accessors
     */
    public function getIsAssignedAttribute()
    {
        return $this->branches()->exists();
    }

    public function getAssignedBranchesCountAttribute()
    {
        return $this->branches()->count();
    }
}
