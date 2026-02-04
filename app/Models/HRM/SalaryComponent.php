<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class SalaryComponent extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Salary Component created',
            'updated' => 'Salary Component updated',
            'deleted' => 'Salary Component deleted',
            'restored' => 'Salary Component restored',
            default => parent::getActivityMessage($event),
        };
    }
}
