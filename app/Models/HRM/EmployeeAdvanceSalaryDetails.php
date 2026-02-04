<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeAdvanceSalaryDetails extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Advance Salary Detail created',
            'updated' => 'Employee Advance Salary Detail updated',
            'deleted' => 'Employee Advance Salary Detail deleted',
            'restored' => 'Employee Advance Salary Detail restored',
            default => parent::getActivityMessage($event),
        };
    }
}
