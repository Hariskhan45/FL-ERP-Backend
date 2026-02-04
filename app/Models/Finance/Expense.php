<?php

namespace App\Models\Finance;

use App\Models\BaseModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Expense extends BaseModel
{
    use HasFactory;

    protected $guarded = [];
    protected $with = ['items'];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Expense created',
            'updated' => 'Expense updated',
            'deleted' => 'Expense deleted',
            'restored' => 'Expense restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function items()
    {
        return $this->hasMany(ExpenseItem::class, 'expense_id', 'id');
    }

    public function deletedBy()
    {
        return $this->belongsTo(User::class, 'deleted_by', 'id');
    }
}
