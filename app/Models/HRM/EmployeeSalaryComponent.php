<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeSalaryComponent extends BaseModel
{
    use HasFactory;

    protected $fillable = [
        'employee_id',
        'user_id',
        'employee_contract_id',
        'salary_component_id',
        'amount',
        'company_id',
        'branch_id',
        'created_by',
        'updated_by'
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Salary Component created',
            'updated' => 'Employee Salary Component updated',
            'deleted' => 'Employee Salary Component deleted',
            'restored' => 'Employee Salary Component restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function salaryComponent()
    {
        return $this->belongsTo(SalaryComponent::class);
    }
}
