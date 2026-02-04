<?php

namespace App\Models\Helpdesk;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Visitor extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Visitor created',
            'updated' => 'Visitor updated',
            'deleted' => 'Visitor deleted',
            'restored' => 'Visitor restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function assignedTo()
    {
        return $this->hasMany(User::class, 'assigned_to');
    }
}
