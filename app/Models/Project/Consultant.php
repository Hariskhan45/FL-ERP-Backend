<?php

namespace App\Models\Project;

use App\Models\BaseModel;
use App\Models\Finance\BankAccount;
use App\Models\General\ContactPerson;
use App\Models\HRM\Address;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Consultant extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Consultant created',
            'updated' => 'Consultant updated',
            'deleted' => 'Consultant deleted',
            'restored' => 'Consultant restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function addresses()
    {
        return $this->hasMany(Address::class, 'relation_id')->where('relation_type', 3)->with('country', 'state', 'city');
    }

    public function contactPersons()
    {
        return $this->hasMany(ContactPerson::class, 'relation_id')->where('relation_type', 3)->with('thumbnail', 'country', 'state', 'city');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', 1);
    }

    public function bankAccounts()
    {
        return $this->hasMany(BankAccount::class, 'account_of_id', 'id')->where('account_of', 5)->with('bank', 'currency');
    }
}
