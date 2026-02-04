<?php

namespace App\Models\Sale;

use App\Models\Admin\Attachment;
use App\Models\BaseModel;
use App\Models\Finance\BankAccount;
use App\Models\General\ContactPerson;
use App\Models\HRM\Address;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Customer extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Customer created',
            'updated' => 'Customer updated',
            'deleted' => 'Customer deleted',
            'restored' => 'Customer restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function customerType()
    {
        return $this->belongsTo(CustomerType::class, 'customer_type_id', 'id');
    }

    public function addresses()
    {
        return $this->hasMany(Address::class, 'relation_id')->where('relation_type', 2)->with('country', 'state', 'city');
    }

    public function contactPersons()
    {
        return $this->hasMany(ContactPerson::class, 'relation_id')->where('relation_type', 2)->with('thumbnail', 'country', 'state', 'city');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function bankAccounts()
    {
        return $this->hasMany(BankAccount::class, 'account_of_id', 'id')->where('account_of', 2)->with('bank', 'currency');
    }

    public function documents()
    {
        return $this->morphMany(Attachment::class, 'source');
    }
}
