<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PayrollRecordItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    public function payrollRecord()
    {
        return $this->belongsTo(PayrollRecord::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function salaryComponent()
    {
        return $this->belongsTo(SalaryComponent::class, 'salary_component_id');
    }
}