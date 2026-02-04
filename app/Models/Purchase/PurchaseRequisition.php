<?php

namespace App\Models\Purchase;

use App\Enums\PurchaseTypeEnum;
use App\Enums\StatusEnum;
use App\Models\BaseModel;
use App\Models\HRM\Department;
use App\Models\HRM\Designation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class PurchaseRequisition extends BaseModel
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'status' => StatusEnum::class,
        'type' => PurchaseTypeEnum::class
    ];

    /**
     * Override to provide custom messages for model.
     */
    protected function getActivityMessage($event): string
    {
        return match ($event) {
            'created' => 'Purchase Requisition created',
            'updated' => 'Purchase Requisition updated',
            'deleted' => 'Purchase Requisition deleted',
            'restored' => 'Purchase Requisition restored',
            default => parent::getActivityMessage($event),
        };
    }

    public function purchaseRequisitionItems()
    {
        return $this->hasMany(PurchaseRequisitionItem::class, 'purchase_requisition_id', 'id')->with('rawProduct', 'unit');
    }

    public function purchaseRequisitionServices()
    {
        return $this->hasMany(PurchaseRequisitionService::class, 'purchase_requisition_id', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->with('employee');
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

    public function designation()
    {
        return $this->belongsTo(Designation::class, 'designation_id', 'id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id', 'id')->with(['thumbnail', 'addresses', 'representatives', 'country', 'state', 'city']);
    }

    public function localPurchaseOrderItems()
    {
        // This assumes that each PurchaseRequisition can have multiple LocalPurchaseOrderItems.
        return $this->hasMany(LocalPurchaseOrderItem::class, 'purchase_requisition_id');
    }
}
