<?php

namespace App\Models\Purchase;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LpoGrn extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'LPO GRN created',
            'updated' => 'LPO GRN updated',
            'deleted' => 'LPO GRN deleted',
            'restored' => 'LPO GRN restored',
            default => parent::getActivityMessage($event),
        };
    }
}
