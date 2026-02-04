<?php

namespace App\Models\HRM;

use App\Models\BaseModel;
use App\Models\Sale\SaleInvoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class EmployeeCommission extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Employee Commission created',
            'updated' => 'Employee Commission updated',
            'deleted' => 'Employee Commission deleted',
            'restored' => 'Employee Commission restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class, 'sale_invoice_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
}
