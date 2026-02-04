<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\Finance\Account;
use App\Models\Finance\BankAccount;
use App\Models\Finance\Cheque;
use App\Models\Finance\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CustomerPayment extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['customer', 'receivingAccount'];

    protected $fillable = [
        'payment_code',
        'payment_method_id',
        'payment_sub_method',
        'transaction_number',
        'customer_id',
        'payment_for',
        'reference_no',
        'payment_date',
        'total_received',
        'discount_amount',
        'is_internal_transfer',
        'receiving_account_id',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Customer Payment created',
            'updated' => 'Customer Payment updated',
            'deleted' => 'Customer Payment deleted',
            'restored' => 'Customer Payment restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function customerPaymentDetails()
    {
        return $this->hasMany(CustomerPaymentItem::class, 'customer_payment_id');
    }

    public function paymentMethod()
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function bankAccount()
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id')->with('bank', 'currency');
    }

    public function receivingAccount()
    {
        return $this->belongsTo(Account::class, 'receiving_account_id');
    }

    public function cheques()
    {
        return $this->hasMany(Cheque::class, 'payment_id')->where('cheque_type', 'customer');
    }
}
