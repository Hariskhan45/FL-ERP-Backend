<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Designation extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Designation created',
            'updated' => 'Designation updated',
            'deleted' => 'Designation deleted',
            'restored' => 'Designation restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeByDepartment($query, $departmentId)
    {
        return $query->where('department_id', $departmentId);
    }
}
