<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeContract extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'contract_date' => 'date',
        'approved_at' => 'date',
        'rejected_at' => 'date',
        'basic_salary' => 'decimal:2',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Contract created',
            'updated' => 'Employee Contract updated',
            'deleted' => 'Employee Contract deleted',
            'restored' => 'Employee Contract restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function salaryComponents()
    {
        return $this->hasMany(EmployeeSalaryComponent::class, 'employee_contract_id');
    }
}
