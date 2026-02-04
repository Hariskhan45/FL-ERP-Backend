<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClientType extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Client Type created',
            'updated' => 'Client Type updated',
            'deleted' => 'Client Type deleted',
            'restored' => 'Client Type restored',
            default => parent::getActivityMessage($event),
        };
    }
}
