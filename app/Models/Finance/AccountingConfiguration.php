<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AccountingConfiguration extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['account'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Account Configuration created',
            'updated' => 'Account Configuration updated',
            'deleted' => 'Account Configuration deleted',
            'restored' => 'Account Configuration restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
