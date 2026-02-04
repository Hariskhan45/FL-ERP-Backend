<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InternalTransfer extends BaseModel
{
    use HasFactory;


    protected $guarded = [];
    protected $with = ['fromAccount', 'toAccount'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Internal Transfer created',
            'updated' => 'Internal Transfer updated',
            'deleted' => 'Internal Transfer deleted',
            'restored' => 'Internal Transfer restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function fromAccount()
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    public function toAccount()
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }
}
