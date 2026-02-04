<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use App\Models\HRM\Employee;
use App\Models\Project\Client;
use App\Models\Project\Consultant;
use App\Models\Purchase\Vendor;
use App\Models\Sale\Customer;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BankAccount extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Bank Account created',
            'updated' => 'Bank Account updated',
            'deleted' => 'Bank Account deleted',
            'restored' => 'Bank Account restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class, 'currency_id', 'id');
    }

    public function accountOf()
    {
        if ($this->account_of == 1) {
            return $this->belongsTo(Vendor::class, 'account_of_id');
        } elseif ($this->account_of == 2) {
            return $this->belongsTo(Customer::class, 'account_of_id');
        } elseif ($this->account_of == 3) {
            return $this->belongsTo(Company::class, 'account_of_id');
        } elseif ($this->account_of == 4) {
            return $this->belongsTo(Employee::class, 'account_of_id');
        } elseif ($this->account_of == 5) {
            return $this->belongsTo(Client::class, 'account_of_id');
        } elseif ($this->account_of == 6) {
            return $this->belongsTo(Consultant::class, 'account_of_id');
        }
        return null;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeVendor($query)
    {
        return $query->where('account_of', 1);
    }

    public function scopeCustomer($query)
    {
        return $query->where('account_of', 2);
    }

    public function scopeCompany($query)
    {
        return $query->where('account_of', 3);
    }

    public function scopeEmployee($query)
    {
        return $query->where('account_of', 4);
    }
}
