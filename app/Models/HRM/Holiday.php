<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Holiday extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Holiday created',
            'updated' => 'Holiday updated',
            'deleted' => 'Holiday deleted',
            'restored' => 'Holiday restored',
            default => parent::getActivityMessage($event),
        };
    }
}
