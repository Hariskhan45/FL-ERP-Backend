<?php

namespace App\Models\Manufacturing;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class FillingSegregationDetail extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Filling Segregation Detail created',
            'updated' => 'Filling Segregation Detail updated',
            'deleted' => 'Filling Segregation Detail deleted',
            'restored' => 'Filling Segregation Detail restored',
            default => parent::getActivityMessage($event),
        };
    }
}
