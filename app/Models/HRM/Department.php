<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Department extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Department created',
            'updated' => 'Department updated',
            'deleted' => 'Department deleted',
            'restored' => 'Department restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function designations()
    {
        return $this->hasMany(Designation::class);
    }

    public function parentDepartment()
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    public function childDepartments()
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
