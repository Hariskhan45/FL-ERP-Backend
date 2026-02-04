<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\EventTypeEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\Cheque;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorPaymentItem;
use App\Models\Purchase\VendorPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;


class VendorPaymentController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                $vendorPayments = VendorPayment::query()->with('vendor', 'vendorBillPaymentDetails.vendorBill', 'cheques')->get();
                
                // Calculate actual amounts considering discounts
                $vendorPayments->each(function ($payment) {
                    $totalWithoutDiscount = $payment->total_paid;
                    $discountAmount = $payment->discount_amount ?? 0;
                    $payment->setAttribute('net_amount', $totalWithoutDiscount - $discountAmount);
                    $payment->setAttribute('total_discounted_amount', $discountAmount);
                });
                
                return $vendorPayments;
            },
            'Vendor Bill Payment List',
            'Failed to fetch Vendor Bill Payment List'
        );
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
        // Basic validation for critical fields only
        $request->validate([
            'vendor_id' => 'required|exists:vendors,id',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'total_paid' => 'required|numeric|min:0',
            'payment_details' => 'required|array|min:1',
            'account_number' => 'nullable|string',
            'bank_id' => 'nullable|integer',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $transactionNumber = generateTransactionNo();
                $accountPayable = AccountingConfiguration::query()
                    ->where('accounting_category', 'purchases')
                    ->where('name', 'payable_account_id')
                    ->first();
                if (!$accountPayable) {
                    throw new \Exception('Account Payable not found');
                }

                $vendorDetails = Vendor::query()->find($request->vendor_id);
                $vendorBillPayment = new VendorPayment();
                $vendorBillPayment->payment_code = generateCode('vendor_bill_payment')['vendor_bill_payment'];
                $vendorBillPayment->vendor_id = $request->vendor_id;
                $vendorBillPayment->payment_date = $request->payment_date ? Carbon::parse($request->payment_date)->format('Y-m-d') : date('Y-m-d');
                $vendorBillPayment->payment_method_id = $request->payment_method_id;
                $vendorBillPayment->payment_sub_method = $request->payment_sub_method;
                $vendorBillPayment->reference_no = $request->reference_no;
                $vendorBillPayment->transaction_number = $request->transaction_number;
                $vendorBillPayment->account_number = $request->account_number;
                $vendorBillPayment->bank_id = $request->bank_id;
                $vendorBillPayment->is_internal_transfer = $request->is_internal_transfer ?? 0;
                $vendorBillPayment->total_paid = $request->total_paid;
                $vendorBillPayment->discount_amount = $request->discount_amount ?? 0;
                $vendorBillPayment->save();

                // Handle paying account assignment
                $payingAccountId = null;
                
                if ($request->use_previous_accounting == 1) {
                    // Try to get paying account from previous payment
                    $previousVendorBillPayment = VendorPayment::query()
                        ->where('vendor_id', $request->vendor_id)
                        ->where('id', '<>', $vendorBillPayment->id)
                        ->latest()
                        ->first();
                    
                    if ($previousVendorBillPayment && $previousVendorBillPayment->paying_account_id) {
                        $payingAccountId = $previousVendorBillPayment->paying_account_id;
                    } elseif ($request->paying_account_id) {
                        // Fall back to current request's paying account
                        $account = Account::query()->where('code', $request->paying_account_id)->first();
                        if (!$account) {
                            throw new \Exception('Invalid paying account provided');
                        }
                        $payingAccountId = $account->id;
                    } else {
                        throw new \Exception('Please select an account paying');
                    }
                } else {
                    // Use current request's paying account
                    if (!$request->paying_account_id) {
                        throw new \Exception('Please select an account paying');
                    }
                    $account = Account::query()->where('code', $request->paying_account_id)->first();
                    if (!$account) {
                        throw new \Exception('Invalid paying account provided');
                    }
                    $payingAccountId = $account->id;
                }
                
                // Update vendor bill payment with the determined paying account
                $vendorBillPayment->update([
                    'paying_account_id' => $payingAccountId,
                ]);
                if ($request->payment_method_id === 2 and $request->payment_sub_method == 'cheque') {
                    if (sizeof($request->cheques) == 0) {
                        throw new \Exception('Cheque Details Required');
                    }
                    $cheques = collect($request->cheques);
                    foreach ($cheques as $cheque) {
                        $chequeDetails = [
                            'cheque_type' => 'vendor',
                            'source_type' => Vendor::class,
                            'source_id' => $request->vendor_id,
                            'payment_id' => $vendorBillPayment->id,
                            'cheque_name' => $cheque['cheque_name'],
                            'cheque_number' => $cheque['cheque_number'],
                            'bank_id' => $cheque['bank_id'],
                            'cheque_amount' => $cheque['cheque_amount'],
                            'cheque_date' => $cheque['cheque_date'],
                            'is_pdc' => Carbon::parse($cheque['cheque_date'])->gt($vendorBillPayment->payment_date) ? 1 : 0,
                            'status' => 'pending',
                        ];

//                        if (isset($cheque['is_pdc']) and $cheque['is_pdc'] == 1) {
//                            $chequeDetails['pdc_date'] = $cheque['pdc_date'];
//                        }
                        $createdCheque = Cheque::query()->create($chequeDetails);
                        $this->recordActivity($createdCheque, 'Cheque Created', EventTypeEnum::CREATED->value);
                    }
                }

                $payments = collect($request->payment_details);
                if (sizeof($payments) === 0) {
                    throw new \Exception('Payment Details Required');
                }
                $totalAccount = 0;
                $totalOpeningBalancePaid = 0;
               foreach ($payments as $payment) {
                    // Calculate discount allocation for this specific bill
                    $totalPaidForBillsWithPayments = collect($request->payment_details)
                        ->where('vendor_bill_id', '!=', 0)
                        ->where('paid_amount', '>', 0)
                        ->sum('paid_amount');
                    
                    $discountForThisBill = 0;
                    if ($totalPaidForBillsWithPayments > 0 && $request->discount_amount > 0 && $payment['paid_amount'] > 0) {
                        $discountForThisBill = ($payment['paid_amount'] / $totalPaidForBillsWithPayments) * $request->discount_amount;
                    }

                    $paymentData = [
                        'vendor_bill_id' => $payment['vendor_bill_id'],
                        'vendor_id' => $vendorBillPayment->vendor_id,
                        'payment_for' => $payment['vendor_bill_id'] === 0 ? 'opening_balance' : 'bill',
                        'cheque_amount' => $payment['cheque_amount'],
                        'cash_amount' => $payment['cash_amount'],
                        'due_amount' => $payment['due_amount'],
                        'paid_amount' => $payment['paid_amount'],
                        'discount_amount' => $discountForThisBill, // Store the discount allocation
                        'is_paid' => $request->payment_method_id === 1 ? 1 : $request->payment_method_id === 2 and $request->payment_sub_method == 'cheque' ? 0 : 1,
                    ];

                    if($payment['vendor_bill_id']!=0) {
                        $vendorBillDetails = VendorBill::query()->find($payment['vendor_bill_id']);
                        
                        // Calculate total paid amount including all previous payments and discounts
                        $totalPaidForBill = $vendorBillDetails->vendorPayments()->sum('paid_amount');
                        $totalDiscountForBill = $vendorBillDetails->vendorPayments()->sum('discount_amount');
                        
                        // Calculate effective payment (paid amount + discount allocation for this payment)
                        $effectivePayment = $payment['paid_amount'] + $discountForThisBill;
                        
                        // Calculate total effective payment including all previous payments and discounts
                        $totalEffectivePayment = $totalPaidForBill + $totalDiscountForBill + $effectivePayment;
                        
                        // Update the status based on cumulative effective payment including all discounts
                        if ($totalEffectivePayment < $payment['due_amount']) {
                            $vendorBillDetails->status = StatusEnum::Partial->value;
                        } elseif ($totalEffectivePayment >= $payment['due_amount']) {
                            $vendorBillDetails->status = StatusEnum::Completed->value;
                        }
                        $vendorBillDetails->save();
                        $this->recordActivity($vendorBillDetails, 'Status Updated', EventTypeEnum::UPDATED->value);
                    }

                    if($payment['paid_amount']>0) {
                        Log::info('Creating vendor payment item', [
                            'vendor_payment_id' => $vendorBillPayment->id,
                            'paymentData' => $paymentData,
                            'paid_amount' => $payment['paid_amount']
                        ]);
                        $vendorBillPayment->vendorBillPaymentDetails()->create($paymentData);
                    }
                    if($payment['vendor_bill_id']===0 and $payment['bill_reference']=== 'Opening Balance') {
                        if($request->payment_method_id != 2 and $request->payment_sub_method != 'cheque') {
                            $totalOpeningBalancePaid += $payment['paid_amount'];
                            $vendorDetails->opening_balance -= $payment['paid_amount'];
                            $vendorDetails->save();
                        }
                    }

                    if ($request->payment_method_id === 2 and $request->payment_sub_method == 'cheque') {
                        if (sizeof($request->cheques) == 0) {
                            throw new \Exception('Cheque Details Required');
                        }
                        $cheques = collect($request->cheques);
                        $paidAmount = 0;
                        foreach ($cheques as $cheque) {
                            if(isset($cheque['status']) and $cheque['status']==='cleared') {
                                $paidAmount += $cheque['cheque_amount'];
                            }
                        }
//                        $this->doAccountTransaction(
//                            $accountReceivable->account_id,
//                            $accountReceivable->decrease,
//                            'Sale invoice receivable amount credited',
//                            $paidAmount,
//                            'customer_payment',
//                            CustomerPayment::class,
//                            $customerPayment->id,
//                        );
                    } else {
                        if($payment['vendor_bill_id']!=0) {
                            $totalAccount += $payment['paid_amount'];
                            if($payment['paid_amount']>0) {
                                $this->doAccountTransaction(
                                    $accountPayable->account_id,
                                    $accountPayable->decrease,
                                    'Vendor bill payable amount debited',
                                    $payment['paid_amount'],
                                    'vendor_bill_payment',
                                    VendorPayment::class,
                                    $vendorBillPayment->id,
                                    $transactionNumber
                                );
                            }
                        }
//                        else {
//                            $totalOpeningBalancePaid += $payment['paid_amount'];
//                        }
                    }
                }

                if ($totalAccount > 0) {
                    $this->doAccountTransaction(
                        $vendorBillPayment->paying_account_id,
                        'credit',
                        'Vendor Bill payment added',
                        $totalAccount,
                        'vendor_bill_payment',
                        VendorPayment::class,
                        $vendorBillPayment->id,
                        $transactionNumber
                    );
                }

                if($totalOpeningBalancePaid>0) {
                    $vendorDetail = Vendor::query()->find($request->vendor_id);
                    if($vendorDetail->opening_balance>0) {
                        $vendorDetail->opening_balance -= $totalOpeningBalancePaid;
                        $vendorDetail->save();
                    }
                    $this->doAccountTransaction(
                        $accountPayable->account_id,
                        $accountPayable->decrease,
                        'Opening balance of vendor paid',
                        $totalOpeningBalancePaid,
                        'vendor_bill_payment',
                        VendorPayment::class,
                        $vendorBillPayment->id,
                        $transactionNumber
                    );

                    $this->doAccountTransaction(
                        $vendorBillPayment->paying_account_id,
                        'credit',
                        'Opening balance paid',
                        $totalOpeningBalancePaid,
                        'vendor_bill_payment',
                        VendorPayment::class,
                        $vendorBillPayment->id,
                        $transactionNumber
                    );
                }

                return $vendorBillPayment;
            },
            'Vendor Bill Payment Created',
            'Failed to create Vendor Bill Payment'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(VendorPayment $billPayment)
    {
        return $this->doDBTransaction(
            function () use ($billPayment) {
                $payment = $billPayment->load('vendor', 'vendorBillPaymentDetails.vendorBill', 'paymentMethod', 'payingAccount', 'cheques');
                
                // Add calculated discount information
                $totalWithoutDiscount = $payment->total_paid;
                $discountAmount = $payment->discount_amount ?? 0;
                $payment->setAttribute('net_amount', $totalWithoutDiscount - $discountAmount);
                $payment->setAttribute('total_discounted_amount', $discountAmount);
                
                return $payment;
            },
            'Vendor Bill Payment Detail',
            'Failed to fetch Vendor Bill Payment Detail'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(VendorPayment $billPayment)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, VendorPayment $billPayment)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(VendorPayment $billPayment)
    {
        //
    }

    public function printVendorPayment(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $vendorPayments = VendorPayment::query()
                ->with('vendor')
                ->whereIn('id', $request->ids)
                ->get();

            foreach ($vendorPayments as $vendorPayment) {
                $this->recordActivity($vendorPayment, "Vendor Payment Printed", EventTypeEnum::PRINTED->value);
            }
            return $vendorPayments;
        }, 'Vendor Bill Fetched', 'Vendor Bill Fetching Failed');
    }
}
