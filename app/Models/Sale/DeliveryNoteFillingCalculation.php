<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DeliveryNoteFillingCalculation extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Delivery Note Filling Calculation created',
            'updated' => 'Delivery Note Filling Calculation updated',
            'deleted' => 'Delivery Note Filling Calculation deleted',
            'restored' => 'Delivery Note Filling Calculation restored',
            default => parent::getActivityMessage($event),
        };
    }

}
