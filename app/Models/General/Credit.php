<?php

namespace App\Models\General;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Credit extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Contact Person created',
            'updated' => 'Contact Person updated',
            'deleted' => 'Contact Person deleted',
            'restored' => 'Contact Person restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function source()
    {
        return $this->morphTo('source');
    }

    public function transactionSource()
    {
        return $this->morphTo('transaction_source');
    }
}
