<?php

namespace App\Models\Sale;

use App\Enums\PaymentStatusEnum;
use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class CustomerPaymentItem extends BaseModel
{
    use HasFactory;

    protected $table = 'customer_payment_items';
    protected $guarded = [];

    protected $casts = [
        'is_paid' => PaymentStatusEnum::class,
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Customer Payment Item created',
            'updated' => 'Customer Payment Item updated',
            'deleted' => 'Customer Payment Item deleted',
            'restored' => 'Customer Payment Item restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class);
    }

    public function customerPayment()
    {
        return $this->belongsTo(CustomerPayment::class);
    }

    /**
     * Calculate payment status based on received amount vs due amount
     */
    public function calculatePaymentStatus(): PaymentStatusEnum
    {
        if ($this->received_amount <= 0) {
            return PaymentStatusEnum::PENDING;
        } elseif ($this->received_amount >= $this->due_amount) {
            return PaymentStatusEnum::COMPLETED;
        } else {
            return PaymentStatusEnum::PARTIAL;
        }
    }

    /**
     * Update payment status based on received amount
     */
    public function updatePaymentStatus(): void
    {
        $this->is_paid = $this->calculatePaymentStatus();
        $this->save();
    }
}
