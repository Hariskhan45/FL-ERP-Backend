<?php

namespace App\Models\Sale;

use App\Models\Admin\Attachment;
use App\Models\Admin\StatusTracking;
use App\Models\BaseModel;
use App\Models\General\ContactPerson;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleOrder extends BaseModel
{
    use HasFactory;
    protected $guarded = [];
    protected $casts = [
        'batch_numbers' => 'array',
        'is_overall_discount' => 'boolean',
        'status' => 'string',
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Sale Order created',
            'updated' => 'Sale Order updated',
            'deleted' => 'Sale Order deleted',
            'restored' => 'Sale Order restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function contactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id');
    }

    public function salesperson()
    {
        return $this->belongsTo(User::class, 'salesperson_id');
    }

    public function items()
    {
        return $this->hasMany(SaleOrderItem::class, 'sale_order_id', 'id');
    }

    public function saleInvoice()
    {
        return $this->belongsTo(SaleInvoice::class, 'sale_invoice_id', 'id');
    }

    public function saleInvoices()
    {
        return $this->hasMany(SaleInvoice::class, 'sale_order_id', 'id');
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'id');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'source');
    }

    public function statusTracking()
    {
        return $this->morphMany(StatusTracking::class, 'source');
    }

    public function deliveryCountry()
    {
        return $this->belongsTo(\App\Models\Admin\Country::class, 'delivery_country_id');
    }

    public function deliveryState()
    {
        return $this->belongsTo(\App\Models\Admin\State::class, 'delivery_state_id');
    }

    public function deliveryCity()
    {
        return $this->belongsTo(\App\Models\Admin\City::class, 'delivery_city_id');
    }

    /**
     * Check if the sale order is completed based on delivery and invoicing
     */
    public function isCompleted()
    {
        // Get all sale order items
        $items = $this->items;
        
        if ($items->isEmpty()) {
            return false;
        }

        // Check if all items have been delivered through delivery notes
        $deliveryNotes = $this->deliveryNotes();
        $totalDelivered = 0;
        
        foreach ($deliveryNotes as $deliveryNote) {
            foreach ($deliveryNote->deliveryNoteItems as $deliveryItem) {
                // Match items by product/raw product
                foreach ($items as $orderItem) {
                    if ($this->itemsMatch($orderItem, $deliveryItem)) {
                        $totalDelivered += $deliveryItem->delivered_quantity;
                        break;
                    }
                }
            }
        }

        // Check if all items have been invoiced
        $invoices = $this->saleInvoices;
        $totalInvoiced = 0;
        
        foreach ($invoices as $invoice) {
            foreach ($invoice->saleInvoiceItems as $invoiceItem) {
                foreach ($items as $orderItem) {
                    if ($this->itemsMatch($orderItem, $invoiceItem)) {
                        $totalInvoiced += $invoiceItem->quantity;
                        break;
                    }
                }
            }
        }

        // Check if all items are fully delivered and invoiced
        $totalOrdered = $items->sum('quantity');
        
        return $totalDelivered >= $totalOrdered && $totalInvoiced >= $totalOrdered;
    }

    /**
     * Check if two items match based on product/raw product
     */
    protected function itemsMatch($orderItem, $item)
    {
        // Match by product assembly ID
        if ($orderItem->product_assembly_id && $item->product_assembly_id) {
            return $orderItem->product_assembly_id === $item->product_assembly_id;
        }

        // Match by raw product ID
        if ($orderItem->raw_product_id && $item->raw_product_id) {
            return $orderItem->raw_product_id === $item->raw_product_id;
        }

        // Match by description if no product IDs
        if ($orderItem->description && $item->description) {
            return $orderItem->description === $item->description;
        }

        return false;
    }

    /**
     * Get delivery notes associated with this sale order
     */
    public function deliveryNotes()
    {
        return $this->hasMany(DeliveryNote::class, 'sale_order_id', 'id');
    }
}
