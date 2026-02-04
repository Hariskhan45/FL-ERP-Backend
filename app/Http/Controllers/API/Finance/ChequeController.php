<?php

namespace App\Http\Controllers\API\Finance;

use App\Enums\EventTypeEnum;
use App\Enums\PaymentStatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\Attachment;
use App\Models\Admin\StatusTracking;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\Cheque;
use App\Models\Purchase\VendorPayment;
use App\Models\Purchase\VendorPaymentItem;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\CustomerPaymentItem;
use Illuminate\Http\Request;
use App\Models\Finance\AccountTransaction;
class ChequeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Cheque::query()
                ->with('bank', 'source', 'paymentThrough')
                ->get();
        }, 'Cheques retrieved successfully.', 'Cheques retrieval failed.');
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
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(Cheque $cheque)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Cheque $cheque)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Cheque $cheque)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Cheque $cheque)
    {
        //
    }

//    public function updateChequeStatus(Request $request, Cheque $cheque)
//    {
//        return $this->doDBTransaction(function () use ($request, $cheque) {
//            if ($request->hasFile('attachment')) {
//                $fileId = uploadMedia($request->file('attachment'), 'cheque_attachments');
//
//                $name = 'Cheque';
//                if ($request->upload_type == 'clearance') {
//                    $name = 'Clearance';
//                } else if ($request->upload_type == 'return') {
//                    $name = 'Return';
//                } else if ($request->upload_type == 'bounce') {
//                    $name = 'Bounce';
//                } else if ($request->upload_type == 'cancel') {
//                    $name = 'Cancel';
//                } else if ($request->upload_type == 'cheque') {
//                    $name = 'Cheque';
//                }
//                Attachment::query()->create([
//                    'name' => $name . ' Attachment',
//                    'file_id' => $fileId,
//                    'source_id' => $cheque->id,
//                    'source_type' => Cheque::class,
//                ]);
//
//                StatusTracking::query()->create([
//                    'status' => $request->status,
//                    'source_id' => $cheque->id,
//                    'source_type' => Cheque::class,
//                    'tracking_through' => 'cheque',
//                    'remarks' => $request->remarks,
//                ]);
//            }
//
//            $cheque->status = $request->status;
//            $cheque->save();
//
//            if($request->status==='cleared') {
//                $source = $cheque->source;
//                $remaining = $source->opening_balance - $cheque->cheque_amount;
//                $source->opening_balance = $source->opening_balance>0 ? $source->opening_balance - $cheque->cheque_amount : 0;
//                $source->save();
//                if($remaining>0) {
//                    if($source->cheque_type==='vendor') {
//
//                    } else {
//                        $pendingPayments = CustomerPaymentItem::query()->where('is_paid', 0)->get();
//                        foreach($pendingPayments as $pendingPayment) {
//                            if($remaining>0) {
//                                $remaining = $remaining - $pendingPayment->received_amount - $remaining;
//                                $pendingPayment->is_paid = 1;
//                                $pendingPayment->save();
//                            }
//                        }
//                    }
//                }
//
//            }
//
//            return $cheque;
//        }, 'Cheque status updated successfully.', 'Cheque status update failed.');
//    }

    public function updateChequeStatus(Request $request, Cheque $cheque)
    {
        return $this->doDBTransaction(function () use ($request, $cheque) {
            // Validate the request
            $request->validate([
                'status' => 'required|in:received,cleared,bounced,returned,cancelled,pending',
                'upload_type' => 'nullable|string',
                'attachment' => 'nullable|file',
                'remarks' => 'nullable|string',
            ]);
          	$accountReceivable = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->first();
            if (!$accountReceivable) {
                return $this->sendError('Please select an account for receivables.', 500);
            }

            $transactionNumber = generateTransactionNo();
            $accountPayable = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'payable_account_id')
                ->first();
            if (!$accountPayable) {
                throw new \Exception('Account Payable not found');
            }

            if ($request->hasFile('attachment')) {
                $fileId = uploadMedia($request->file('attachment'), 'cheque_attachments');

                $name = match ($request->upload_type) {
                    'clearance' => 'Clearance',
                    'return' => 'Return',
                    'bounce' => 'Bounce',
                    'cancel' => 'Cancel',
                    default => 'Cheque',
                };

                Attachment::query()->create([
                    'name' => $name . ' Attachment',
                    'file_id' => $fileId,
                    'source_id' => $cheque->id,
                    'source_type' => Cheque::class,
                    'attachment_for' => 'cheque_status_update', // Add the missing required field
                ]);

                StatusTracking::query()->create([
                    'status' => $request->status,
                    'source_id' => $cheque->id,
                    'source_type' => Cheque::class,
                    'tracking_through' => 'cheque',
                    'remarks' => $request->remarks,
                ]);
            }

            // Map frontend status values to database enum values
            $statusMapping = [
                'received' => 'pending',
                'cleared' => 'cleared',
                'bounced' => 'bounced',
                'returned' => 'returned',
                'cancelled' => 'cancelled',
                'pending' => 'pending',
            ];
            
            $mappedStatus = $statusMapping[$request->status] ?? 'pending';
            $cheque->status = $mappedStatus;
            $cheque->save();

            $source = $cheque->source;
            if ($mappedStatus === 'cleared') {
                //$remaining = max($source->opening_balance>$cheque->cheque_amount ? $source->opening_balance - $cheque->cheque_amount : , 0);
                //$source->opening_balance = $remaining;
                //$source->save();

                if ($cheque->cheque_type === 'customer') {
                    // Update customer payment items to mark as completed if cheque is cleared
                    CustomerPaymentItem::where('customer_payment_id', $cheque->payment_id)
                        ->update(['is_paid' => PaymentStatusEnum::COMPLETED]);

                    $customerPayments = CustomerPaymentItem::query()
                        ->where('customer_payment_id', $cheque->payment_id)
                        ->where('is_paid', PaymentStatusEnum::PENDING)
                        ->get();
             		$customerPaymentDetails = CustomerPayment::query()->where('customer_id', $cheque->source_id)->find($cheque->payment_id);
                  	$customer = Customer::query()->find($cheque->source_id);

                    $clearedAmount = $cheque->cheque_amount;
                    $totalMarked = 0;

                    foreach ($customerPayments as $paymentItem) {
                        if ($totalMarked + $paymentItem->received_amount <= $clearedAmount) {
                            // Update to use the new enum
                            $paymentItem->update(['is_paid' => PaymentStatusEnum::COMPLETED]);
                            $totalMarked += $paymentItem->received_amount;
                        }

                        if ($totalMarked >= $clearedAmount) {
                            break;
                        }
                    }

                  	$this->doAccountTransaction(
                        $accountReceivable->account_id,
                        $accountReceivable->decrease,
                        'Sale invoice receivable amount credited',
                        $totalMarked,
                        'customer_payment',
                        CustomerPayment::class,
                        $cheque->payment_id,
                        $transactionNumber
                    );

                    $this->doAccountTransaction(
                        $customerPaymentDetails->receiving_account_id,
                        'debit',
                        'Amount received',
                        $totalMarked,
                        'customer_payment',
                        CustomerPayment::class,
                        $cheque->payment_id,
                        $transactionNumber
                    );

                  //foreach ($pendingPayments as $pendingPayment) {
                  //      if ($remaining <= 0) {
                  //          break;
                  //      }
//
                  //      if ($remaining >= $pendingPayment->received_amount) {
                  //          // Full payment covered, mark as paid
                  //          $remaining -= $pendingPayment->received_amount;
                  //        	$totalAmount += $pendingPayment->received_amount;
                  //          $pendingPayment->is_paid = 1;
                  //      } else {
                  //          // Partial payment case (if needed)
                  //          $remaining = 0;
                  //      }
//
                  //      $pendingPayment->save();
                  //  }
                } elseif($cheque->cheque_type === 'vendor') {
                    $pendingPayments = VendorPaymentItem::query()
                        ->where('is_paid', 0)
                        ->where('vendor_payment_id', $cheque->payment_id)
                        ->get();
                    $vendorPaymentDetails = VendorPayment::query()->where('vendor_id', $cheque->source_id)->find($cheque->payment_id);
                    $clearedAmount = $cheque->cheque_amount;
                    $totalMarked = 0;

                    foreach ($pendingPayments as $paymentItem) {
                        if ($totalMarked + $paymentItem->paid_amount <= $clearedAmount) {
                            $paymentItem->update(['is_paid' => 1]);
                            $totalMarked += $paymentItem->paid_amount;
                        }

                        if ($totalMarked >= $clearedAmount) {
                            break;
                        }
                    }

                    $this->doAccountTransaction(
                        $accountPayable->account_id,
                        $accountPayable->decrease,
                        'Vendor bill amount debited',
                        $totalMarked,
                        'vendor_bill_payment',
                        VendorPayment::class,
                        $cheque->payment_id,
                        $transactionNumber
                    );

                    $this->doAccountTransaction(
                        $vendorPaymentDetails->paying_account_id,
                        'credit',
                        'Amount paid',
                        $totalMarked,
                        'vendor_bill_payment',
                        VendorPayment::class,
                        $cheque->payment_id,
                        $transactionNumber
                    );
                }
            } elseif ($mappedStatus === 'returned' || $mappedStatus === 'bounced') {
                // Handle returned/bounced cheques - delete the related payment
                if ($cheque->cheque_type === 'customer') {
                    // If cheque is returned/bounced, delete the related customer payment
                    $customerPayment = CustomerPayment::find($cheque->payment_id);
                    if ($customerPayment) {
                        // Delete related account transactions
                        AccountTransaction::where('source_type', CustomerPayment::class)
                            ->where('source_id', $customerPayment->id)
                            ->delete();
                        
                        // Delete related customer payment items
                        $customerPayment->customerPaymentDetails()->delete();
                        
                        // Delete the customer payment
                        $customerPayment->delete();
                        
                        $this->recordActivity($customerPayment, 'Customer Payment deleted due to returned cheque', EventTypeEnum::DELETED->value);
                    }
                } elseif ($cheque->cheque_type === 'vendor') {
                    // Find the vendor payment associated with this cheque
                    $vendorPayment = VendorPayment::find($cheque->payment_id);
                    
                    if ($vendorPayment) {
                        // Delete all related account transactions
                        AccountTransaction::where('source_type', VendorPayment::class)
                            ->where('source_id', $vendorPayment->id)
                            ->delete();
                        
                        // Delete all related vendor payment details
                        $vendorPayment->vendorBillPaymentDetails()->delete();
                        
                        // Delete the vendor payment itself
                        $vendorPayment->delete();
                        
                        // Record activity for tracking
                        $this->recordActivity($cheque, 'Cheque ' . ucfirst($mappedStatus) . ' - Payment Deleted', EventTypeEnum::UPDATED->value);
                    }
                }
                
                // Update cheque status and delete the cheque record
                $this->recordActivity($cheque, 'Cheque ' . ucfirst($mappedStatus), EventTypeEnum::UPDATED->value);
            }

            return $cheque;
        }, 'Cheque status updated successfully.', 'Cheque status update failed.');
    }

}
