<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class UserLoginRule extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'User Login Rule created',
            'updated' => 'User Login Rule updated',
            'deleted' => 'User Login Rule deleted',
            'restored' => 'User Login Rule restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }
}
