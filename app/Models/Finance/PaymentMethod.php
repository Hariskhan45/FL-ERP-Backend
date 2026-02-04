<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use App\Models\Sale\CustomerPayment;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PaymentMethod extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Payment Method created',
            'updated' => 'Payment Method updated',
            'deleted' => 'Payment Method deleted',
            'restored' => 'Payment Method restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function customerPayment()
    {
        return $this->hasMany(CustomerPayment::class);
    }
}
