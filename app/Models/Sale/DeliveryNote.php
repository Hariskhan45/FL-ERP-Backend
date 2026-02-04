<?php

namespace App\Models\Sale;

use App\Models\BaseModel;
use App\Models\General\ContactPerson;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class DeliveryNote extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Delivery Note created',
            'updated' => 'Delivery Note updated',
            'deleted' => 'Delivery Note deleted',
            'restored' => 'Delivery Note restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function deliveryNoteItems()
    {
        return $this->hasMany(DeliveryNoteItem::class, 'delivery_note_id');
    }


    public function salesman()
    {
        return $this->belongsTo(User::class, 'salesman_id')->with('employee');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function contactPerson()
    {
        return $this->belongsTo(ContactPerson::class, 'contact_person_id');
    }

    public function saleInvoice()
    {
        return $this->hasOne(DeliveryNoteSaleInvoice::class, 'delivery_note_id');
    }

    public function deliveryNoteSaleInvoices()
    {
        return $this->hasMany(DeliveryNoteSaleInvoice::class, 'delivery_note_id');
    }

    public function saleInvoices()
    {
        return $this->belongsToMany(SaleInvoice::class, 'delivery_note_sale_invoices', 'delivery_note_id', 'sale_invoice_id');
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
}
