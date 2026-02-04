<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CustomerType extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Customer Type created',
            'updated' => 'Customer Type updated',
            'deleted' => 'Customer Type deleted',
            'restored' => 'Customer Type restored',
            default => parent::getActivityMessage($event),
        };
    }

}
