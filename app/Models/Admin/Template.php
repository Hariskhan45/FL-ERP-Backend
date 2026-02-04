<?php

namespace App\Models\Admin;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Template extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Template created',
            'updated' => 'Template updated',
            'deleted' => 'Template deleted',
            'restored' => 'Template restored',
            default => parent::getActivityMessage($event),
        };
    }
}
