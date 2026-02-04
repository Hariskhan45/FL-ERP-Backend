<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ExpenseItem extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $appends = ['sub_total'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Expense Item created',
            'updated' => 'Expense Item updated',
            'deleted' => 'Expense Item deleted',
            'restored' => 'Expense Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function expense()
    {
        return $this->belongsTo(Expense::class, 'expense_id', 'id');
    }

    public function account()
    {
        return $this->belongsTo(Account::class, 'account_id', 'id');
    }

    public function taxCategory()
    {
        return $this->belongsTo(TaxCategory::class, 'tax_category_id', 'id');
    }

    public function getSubTotalAttribute()
    {
        return $this->quantity * $this->amount;
    }
}
