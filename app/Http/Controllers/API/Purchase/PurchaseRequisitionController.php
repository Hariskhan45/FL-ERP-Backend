<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\EventTypeEnum;
use App\Enums\GenerationTypeEnum;
use App\Enums\PurchaseTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Inventory\RawProduct;
use App\Models\Purchase\PurchaseRequisition;
use App\Models\Purchase\PurchaseRequisitionItem;
use App\Models\Purchase\PurchaseRequisitionStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseRequisitionController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return PurchaseRequisition::query()->with(['employee', 'department', 'designation'])->get();
        }, 'Purchase Requisitions retrieved successfully', 'Failed to retrieve Purchase Requisitions');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $purchaseRequisition = new PurchaseRequisition();
            $purchaseRequisition->user_id = $request->user_id;
            $purchaseRequisition->pr_title = $request->pr_title;
            $purchaseRequisition->pr_code = generateCode('purchase_requisition')['purchase_requisition'];
            $purchaseRequisition->description = $request->description;
            $purchaseRequisition->status = StatusEnum::Pending->value;
            $purchaseRequisition->type = $request->type;
            $purchaseRequisition->generation_type = GenerationTypeEnum::MANUAL;
            $purchaseRequisition->department_id = $request->department_id;
            $purchaseRequisition->designation_id = $request->designation_id;
            $purchaseRequisition->requisition_date = Carbon::parse($request->requisition_date)->format('Y-m-d');
            $purchaseRequisition->save();

            $items = $request->items;
            if ($request->type == 'Material') {
                foreach ($items as $item) {
                    $rawProduct = RawProduct::query()->find($item['raw_product_id']);
                    $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                    if (!$rawProduct) {
                        throw new \Exception('Raw Product not found');
                    }

                    if ($item['quantity'] > 0) {
                        $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                        $purchaseRequisition->purchaseRequisitionItems()->create([
                            'raw_product_id' => $rawProduct->id,
                            'quantity' => $item['quantity'],
                            'unit_id' => $rawProduct->sub_unit_id,
                            'unit_price' => $valuationPrice,
                            'total_price' => $valuationPrice * $item['quantity'],
                            'description' => $item['description'] ?? ''
                        ]);
                    }
                }
            } elseif ($request->type == 'Service') {
                foreach ($items as $item) {
                    $purchaseRequisition->purchaseRequisitionServices()->create([
                        'service_name' => $item['name'],
                        'asset_id' => $item['asset_id'],
                        'description' => $item['description']
                    ]);
                }
            }
            return $purchaseRequisition;
        }, 'Purchase Requisition Created', 'Purchase Requisition Creation Failed');
    }

    /**
     * Display the specified resource.
     */
    public function show(PurchaseRequisition $purchaseRequisition)
    {
        return $this->doDBTransaction(function () use ($purchaseRequisition) {
            return PurchaseRequisition::query()
                ->with('employee', 'department', 'designation', 'purchaseRequisitionItems')
                ->find($purchaseRequisition->id);
        }, 'Purchase Requisition retrieved successfully', 'Failed to retrieve Purchase Requisition');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PurchaseRequisition $purchaseRequisition)
    {
        return $this->doDBTransaction(function () use ($purchaseRequisition) {
            $data = PurchaseRequisition::query()
                ->with('employee', 'department', 'designation', 'lpo')
                ->find($purchaseRequisition->id);
            if ($data->type == PurchaseTypeEnum::MATERIAL) {
                $data->items = $data->purchaseRequisitionItems;
            } elseif ($data->type == PurchaseTypeEnum::SERVICE) {
                $data->items = $data->purchaseRequisitionServices;
            } else {
                $data->items = [];
            }
            return $data;
        }, 'Purchase Requisition retrieved successfully', 'Failed to retrieve Purchase Requisition');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PurchaseRequisition $purchaseRequisition)
    {
        return $this->doDBTransaction(function () use ($request, $purchaseRequisition) {
            $purchaseRequisition->pr_title = $request->pr_title;
            $purchaseRequisition->description = $request->description;
            $purchaseRequisition->status = $request->status;
            $purchaseRequisition->type = $request->type;
            $purchaseRequisition->generation_type = GenerationTypeEnum::MANUAL->value;
            $purchaseRequisition->department_id = $request->department_id;
            $purchaseRequisition->designation_id = $request->designation_id;
            $purchaseRequisition->requisition_date = $request->requisition_date ? Carbon::parse($request->requisition_date)->format('Y-m-d') : date('Y-m-d');
            $purchaseRequisition->save();

            $items = $request->items;
            if ($request->type == 'Material') {
                foreach ($items as $item) {
                    $purchaseRequisition->purchaseRequisitionItems()->updateOrCreate([
                        'raw_product_id' => $item['raw_product_id'],
                        'quantity' => $item['quantity'],
                        'unit_id' => $item['unit_id'],
                        'unit_price' => $item['unit_price'],
                        'total_price' => $item['quantity'] * $item['unit_price'],
                        'description' => $item['description'] ?? ''
                    ]);
                }
            } elseif ($request->type == 'Service') {
                foreach ($items as $item) {
                    $purchaseRequisition->purchaseRequisitionServices()->updateOrCreate([
                        'service_name' => $item['name'],
                        'asset_id' => $item['asset_id'],
                        'description' => $item['description']
                    ]);
                }
            }
            return $purchaseRequisition;
        }, 'Purchase Requisition Updated', 'Purchase Requisition Update Failed');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PurchaseRequisition $purchaseRequisition)
    {
        return $this->doDBTransaction(function () use ($purchaseRequisition) {
            if ($purchaseRequisition->delete()) {
                $purchaseRequisition->purchaseRequisitionItems()->delete();
            }
        }, 'Purchase Requisition Deleted', 'Purchase Requisition Deletion Failed');
    }

    public function getPurchaseRequisitionStatuses()
    {
        return $this->doDBTransaction(function () {
            return PurchaseRequisitionStatus::all();
        }, 'Purchase Requisition Statuses retrieved successfully', 'Failed to retrieve Purchase Requisition Statuses');
    }

    public function getPurchaseRequisitionItems(PurchaseRequisition $purchaseRequisition)
    {
        return $this->doDBTransaction(function () use ($purchaseRequisition) {
            return $purchaseRequisition->purchaseRequisitionItems;
        }, 'Purchase Requisition Items retrieved successfully', 'Failed to retrieve Purchase Requisition Items');
    }

    public function getPurchaseRequisitionByStatus()
    {

        return $this->doDBTransaction(function () {
            $purchaseRequisitions = PurchaseRequisition::all();
            $data = [];

            foreach ($purchaseRequisitions as $purchaseRequisition) {
                $requisitionItems = PurchaseRequisitionItem::query()
                    ->where('purchase_requisition_id', $purchaseRequisition->id)
                    ->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
                    ->where('quantity', '>', 0)
                    ->get();
                $data[] = [
                    ...$purchaseRequisition->toArray(),
                    'purchaseRequisitionItems' => $requisitionItems
                ];
            }

            return $data;
//            return PurchaseRequisition::with([
////                'employee',
////                'department',
////                'designation',
//                'purchaseRequisitionItems' => function ($query) {
//                    $query->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
//                        ->where('quantity', '>', 0);
//                }
//            ])
////                ->whereHas('purchaseRequisitionItems', function ($query) {
////                    $query->whereIn('status', [StatusEnum::Pending->value, StatusEnum::Partial->value])
////                        ->where('quantity', '>', 0);
////                })
////                ->whereHas('purchaseRequisitionItems')
//                ->get();
        }, 'Purchase Requisition Items retrieved successfully', 'Failed to retrieve Purchase Requisition Items');
    }

    public function markComplete(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $requisitions = PurchaseRequisitionItem::query()
                ->whereIn('id', $request->ids)
                ->get();

            foreach ($requisitions as $requisition) {
                $requisition->status = StatusEnum::Completed->value;
                $requisition->save();
            }
            return $requisitions;
        }, 'Purchase Requisition Items Marked Complete', 'Failed to mark Purchase Requisition Items Complete');
    }

    public function printPurchaseRequisitions(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $requisitions = PurchaseRequisition::query()
                ->with([
                    'employee',
                    'department',
                    'designation',
                    'purchaseRequisitionItems'
                ])->whereIn('id', $request->ids)
                ->get();

            if ($request->type === 'label') {
                $message = 'Purchase Requisition Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Purchase Requisition Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($requisitions as $requisition) {
                $this->recordActivity($requisition, $message, $event);
            }
            return $requisitions;
        }, 'Purchase Requisition Printed', 'Failed to print Purchase Requisition');
    }

        /**
     * Get pending Purchase Requisitions that haven't been fully processed yet
     */
    public function getPendingPurchaseRequisitions()
    {
        return $this->doDBTransaction(function () {
            return PurchaseRequisition::query()
                ->with([
                    'employee',
                    'department', 
                    'designation'
                ])
                ->whereIn('status', ['pending', 'partial', 'approved', 'in-review'])
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                          ->from('local_purchase_order_items')
                          ->whereColumn('local_purchase_order_items.purchase_requisition_id', 'purchase_requisitions.id')
                          ->whereNull('local_purchase_order_items.deleted_at');
                })
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                          ->from('vendor_bills')
                          ->whereColumn('vendor_bills.pr_id', 'purchase_requisitions.id')
                          ->where('vendor_bills.status', '!=', 'cancelled')
                          ->whereNull('vendor_bills.deleted_at');
                })
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function ($pr) {
                    // Calculate total estimated amount from requisition items
                    $totalEstimatedAmount = $pr->purchaseRequisitionItems->sum('total_price');
                    
                    return [
                        'id' => $pr->id,
                        'pr_code' => $pr->pr_code,
                        'requisition_type' => $pr->type,
                        'requested_by_id' => $pr->user_id,
                        'requested_by' => $pr->employee ? [
                            'id' => $pr->employee->id,
                            'name' => $pr->employee->name,
                            'employee_code' => null, // Simplified for now
                        ] : null,
                        'department_id' => $pr->department_id,
                        'department' => $pr->department ? [
                            'id' => $pr->department->id,
                            'name' => $pr->department->name,
                        ] : null,
                        'status' => $pr->status,
                        'created_at' => $pr->created_at,
                        'required_date' => $pr->requisition_date,
                        'total_estimated_amount' => $totalEstimatedAmount,
                        'description' => $pr->description,
                        'pr_title' => $pr->pr_title,
                        'designation_id' => $pr->designation_id,
                        'designation' => $pr->designation ? [
                            'id' => $pr->designation->id,
                            'name' => $pr->designation->name,
                        ] : null,
                        'generation_type' => $pr->generation_type,
                    ];
                });
        }, 'Pending Purchase Requisitions retrieved successfully.', 'Failed to retrieve pending Purchase Requisitions.');
    }
}
