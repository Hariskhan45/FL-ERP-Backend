<?php

namespace App\Http\Controllers\API\Sale;

use App\Enums\EventTypeEnum;
use App\Enums\PaymentStatusEnum;
use App\Enums\StatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\Cheque;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\CustomerPaymentItem;
use App\Models\Sale\SaleInvoice;
use App\Models\Finance\AccountTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CustomerPaymentController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return CustomerPayment::query()
                ->with(['customer', 'paymentMethod', 'customerPaymentDetails', 'bankAccount', 'cheques.bank'])
                ->get();
        }, 'Customer payments retrieved successfully.', 'Customer payments retrieval failed.');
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
            $transactionNumber = generateTransactionNo();
            $accountReceivable = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->first();
            if (!$accountReceivable) {
                return $this->sendError('Please select an account for receivables.', 500);
            }

            $customerDetails = Customer::query()->find($request->customer_id);
            $customerPayment = new CustomerPayment();
            $customerPayment->payment_code = generateCode('customer_payment')['customer_payment'];
            $customerPayment->customer_id = $request->customer_id;
            $customerPayment->payment_date = $request->payment_date ? Carbon::parse($request->payment_date)->format('Y-m-d') : date('Y-m-d');
            $customerPayment->payment_method_id = $request->payment_method_id;
            $customerPayment->payment_sub_method = $request->payment_sub_method;
            
            if ($request->has('payment_for')) {
                $customerPayment->payment_for = $request->payment_for;
            }
            
            $customerPayment->reference_no = $request->reference_no;
            $customerPayment->discount_amount = $request->discount_amount ?? 0;
            $customerPayment->transaction_number = $request->transaction_number;
            $customerPayment->is_internal_transfer = 0;
            $customerPayment->total_received = $request->total_received;
            $customerPayment->save();

            if ($request->use_previous_accounting == 1) {
                $previousCustomerPayment = CustomerPayment::query()
                    ->where('customer_id', $request->customer_id)
                    ->where('id', '<>', $customerPayment->id)
                    ->latest()
                    ->first();

                if (!$previousCustomerPayment and !$request->receiving_account_id) {
                    throw new \Exception('Please select an account where amount to be received');
                } else {
                  $receivingAccount = Account::query()->where('code', $request->receiving_account_id)->first()->id;
                    $customerPayment->update([
                        'receiving_account_id' => $previousCustomerPayment ? $previousCustomerPayment->receiving_account_id : $receivingAccount,
                    ]);
                }
            } else {
                if (!$request->receiving_account_id) {
                    throw new \Exception('Please select an account where amount to be received');
                } else {
                    $customerPayment->update([
                        'receiving_account_id' => Account::query()->where('code', $request->receiving_account_id)->first()->id,
                    ]);
                }
            }

            if ($request->payment_method_id === 2 and $request->payment_sub_method == 'cheque') {
                if (sizeof($request->cheques) == 0) {
                    return $this->sendError('Cheque Details Required');
                }
                $cheques = collect($request->cheques);
                foreach ($cheques as $cheque) {
                    $chequeDetails = [
                        'cheque_type' => 'customer',
                        'source_type' => Customer::class,
                        'source_id' => $request->customer_id,
                        'payment_id' => $customerPayment->id,
                        'cheque_name' => $cheque['cheque_name'],
                        'cheque_number' => $cheque['cheque_number'],
                        'bank_id' => $cheque['bank_id'],
                        'cheque_amount' => $cheque['cheque_amount'],
                        'cheque_date' => $cheque['cheque_date'],
                        'is_pdc' => Carbon::parse($cheque['cheque_date'])->gt($customerPayment->payment_date) ? 1 : 0,
                        'status' => 'pending',
                    ];

                    $createdCheque = Cheque::query()->create($chequeDetails);
                    $this->recordActivity($createdCheque, 'Cheque Created', EventTypeEnum::CREATED->value);
                }
            }

            $payments = collect($request->customer_payment_details);
            if (sizeof($payments) === 0) {
                return $this->sendError('Payment Details Required');
            }
            $totalAmountReceived = 0;
            $totalOpeningBalance = 0;
            
            foreach ($payments as $payment) {
                // Calculate payment status based on amounts
                $isPaid = PaymentStatusEnum::PENDING;
                if ($payment['received_amount'] > 0) {
                    if ($payment['received_amount'] >= $payment['due_amount']) {
                        $isPaid = PaymentStatusEnum::COMPLETED;
                    } else {
                        $isPaid = PaymentStatusEnum::PARTIAL;
                    }
                }

                // For cheque payments, set status to pending initially
                if ($request->payment_method_id === 2 && $request->payment_sub_method == 'cheque') {
                    $isPaid = PaymentStatusEnum::PENDING;
                }

                $paymentData = [
                    'sale_invoice_id' => $payment['sale_invoice_id'],
                    'payment_for' => $payment['sale_invoice_id'] === 0 ? 'opening_balance' : 'invoice',
                    'cheque_amount' => $payment['cheque_amount'],
                    'cash_amount' => $payment['cash_amount'],
                    'due_amount' => $payment['due_amount'],
                    'received_amount' => $payment['received_amount'],
                    'is_paid' => $isPaid,
                ];

                if($payment['sale_invoice_id']!=0) {
                    $saleInvoice = SaleInvoice::query()->find($payment['sale_invoice_id']);
                    
                    $totalReceivedForInvoice = CustomerPaymentItem::where('sale_invoice_id', $payment['sale_invoice_id'])
                        ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])
                        ->sum('received_amount') + $payment['received_amount'];
                    
                    // Get total discount amount for this invoice from all customer payments
                    $totalDiscountForInvoice = CustomerPayment::whereHas('customerPaymentDetails', function($query) use ($payment) {
                        $query->where('sale_invoice_id', $payment['sale_invoice_id'])
                              ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL]);
                    })->sum('discount_amount') + ($request->discount_amount ?? 0);
                    
                    // Include discount amount in the total effective payment
                    $totalEffectivePayment = $totalReceivedForInvoice + $totalDiscountForInvoice;
                    
                    if ($totalEffectivePayment < $saleInvoice->total_amount) {
                        $saleInvoice->status = StatusEnum::Partial->value;
                    } elseif ($totalEffectivePayment >= $saleInvoice->total_amount) {
                        $saleInvoice->status = StatusEnum::Completed->value;
                    }
                    $saleInvoice->save();
                    $this->recordActivity($saleInvoice, 'Status Updated', EventTypeEnum::UPDATED->value);
                }

                if($payment['received_amount']>0) {
                    $customerPayment->customerPaymentDetails()->create($paymentData);
                }

                if($payment['sale_invoice_id']===0 and $payment['payment_reference']==='Opening Balance') {
                    if($request->payment_method_id != 2 and $request->payment_sub_method != 'cheque') {
                        $totalOpeningBalance += $payment['received_amount'];
                        $customerDetails->opening_balance -= $payment['received_amount'];
                        $customerDetails->save();
                    }
                }

                if ($request->payment_method_id === 2 and $request->payment_sub_method == 'cheque') {
                    if (sizeof($request->cheques) == 0) {
                        return $this->sendError('Cheque Details Required');
                    }
                    $cheques = collect($request->cheques);
                    $receivedAmount = 0;
                    foreach ($cheques as $cheque) {
                        if(isset($cheque['status']) and $cheque['status']==='cleared') {
                            $totalAmountReceived += $cheque['cheque_amount'];
                            $receivedAmount += $cheque['cheque_amount'];
                        }
                    }
                } else {
                    if($payment['sale_invoice_id']!=0) {
                        $totalAmountReceived += $payment['received_amount'];
                        if($payment['received_amount']>0) {
                            $this->doAccountTransaction(
                                $accountReceivable->account_id,
                                $accountReceivable->decrease,
                                'Sale invoice receivable amount credited',
                                $payment['received_amount'],
                                'customer_payment',
                                CustomerPayment::class,
                                $customerPayment->id,
                                $transactionNumber
                            );
                        }
                    } else {
                        $totalOpeningBalance += $payment['received_amount'];
                    }
                }
            }

            if ($totalAmountReceived > 0) {
                $this->doAccountTransaction(
                    $customerPayment->receiving_account_id,
                    'debit',
                    'Amount received',
                    $totalAmountReceived,
                    'customer_payment',
                    CustomerPayment::class,
                    $customerPayment->id,
                    $transactionNumber
                );
            }

            if($totalOpeningBalance>0) {
                $customer = Customer::query()->find($request->customer_id);
                if($customer->opening_balance>0) {
                    $customer->opening_balance -= $totalOpeningBalance;
                    $customer->save();
                }
                $this->doAccountTransaction(
                    $accountReceivable->account_id,
                    $accountReceivable->decrease,
                    'Opening balance of customer paid',
                    $totalOpeningBalance,
                    'customer_payment',
                    CustomerPayment::class,
                    $customerPayment->id,
                    $transactionNumber
                );

                $this->doAccountTransaction(
                    $customerPayment->receiving_account_id,
                    'debit',
                    'Opening balance received',
                    $totalOpeningBalance,
                    'customer_payment',
                    CustomerPayment::class,
                    $customerPayment->id,
                    $transactionNumber
                );
            }
            return $customerPayment;
        }, 'Customer payment created successfully.', 'Customer payment creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(CustomerPayment $customerPayment)
    {
        return $this->doDBTransaction(function () use ($customerPayment) {
            return CustomerPayment::query()
                ->with([
                    'customer',
                    'paymentMethod', 
                    'customerPaymentDetails.saleInvoice', 
                    'receivingAccount',
                    'cheques.bank'
                ])
                ->find($customerPayment->id);
        }, 'Customer payment retrieved successfully.', 'Customer payment retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CustomerPayment $customerPayment)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, CustomerPayment $customerPayment)
    {
        return $this->doDBTransaction(function () use ($request, $customerPayment) {
            $request->validate([
                'customer_id' => 'required|exists:customers,id',
                'payment_method_id' => 'required|exists:payment_methods,id',
                'payment_date' => 'nullable|date',
                'total_received' => 'required|numeric|min:0',
                'discount_amount' => 'nullable|numeric|min:0',
                'payment_for' => 'nullable', // Allow both string and integer
                'reference_no' => 'nullable|string',
                'payment_sub_method' => 'nullable|string',
                'transaction_number' => 'nullable|string',
                'receiving_account_id' => 'nullable', // Allow both string and integer
                'customer_payment_details' => 'nullable|array',
                'customer_payment_details.*.sale_invoice_id' => 'nullable|integer',
                'customer_payment_details.*.received_amount' => 'nullable|numeric|min:0',
                'customer_payment_details.*.due_amount' => 'nullable|numeric|min:0',
                'customer_payment_details.*.cash_amount' => 'nullable|numeric|min:0',
                'customer_payment_details.*.cheque_amount' => 'nullable|numeric|min:0',
                'cheques' => 'nullable|array',
                'use_previous_accounting' => 'nullable|boolean',
            ]);

            // Store old values for reversal of accounting transactions
            $oldTotalReceived = $customerPayment->total_received;
            $oldDiscountAmount = $customerPayment->discount_amount ?? 0;

            // Delete old account transactions to recalculate
            AccountTransaction::where('source_type', CustomerPayment::class)
                ->where('source_id', $customerPayment->id)
                ->delete();

            // Update basic customer payment fields
            $customerPayment->customer_id = $request->customer_id;
            $customerPayment->payment_date = $request->payment_date ? Carbon::parse($request->payment_date)->format('Y-m-d') : $customerPayment->payment_date;
            $customerPayment->payment_method_id = $request->payment_method_id;
            $customerPayment->payment_sub_method = $request->payment_sub_method;
            
            if ($request->has('payment_for')) {
                $customerPayment->payment_for = $request->payment_for;
            }
            
            $customerPayment->reference_no = $request->reference_no;
            $customerPayment->discount_amount = $request->discount_amount ?? 0;
            $customerPayment->transaction_number = $request->transaction_number;
            $customerPayment->total_received = $request->total_received;

            // Handle receiving account update
            if ($request->use_previous_accounting == 1) {
                $previousCustomerPayment = CustomerPayment::query()
                    ->where('customer_id', $request->customer_id)
                    ->where('id', '<>', $customerPayment->id)
                    ->latest()
                    ->first();

                if (!$previousCustomerPayment and !$request->receiving_account_id) {
                    throw new \Exception('Please select an account where amount to be received');
                } else {
                    $receivingAccountId = null;
                    if ($request->receiving_account_id) {
                        // Handle both account code (string) and account ID (integer)
                        if (is_numeric($request->receiving_account_id)) {
                            $receivingAccount = Account::query()->where('code', $request->receiving_account_id)->first();
                            $receivingAccountId = $receivingAccount ? $receivingAccount->id : null;
                        } else {
                            $receivingAccountId = (int)$request->receiving_account_id;
                        }
                    }
                    $customerPayment->receiving_account_id = $previousCustomerPayment ? $previousCustomerPayment->receiving_account_id : $receivingAccountId;
                }
            } else {
                if (!$request->receiving_account_id) {
                    throw new \Exception('Please select an account where amount to be received');
                } else {
                    // Handle both account code (string) and account ID (integer)
                    if (is_numeric($request->receiving_account_id)) {
                        $receivingAccount = Account::query()->where('code', $request->receiving_account_id)->first();
                        if ($receivingAccount) {
                            $customerPayment->receiving_account_id = $receivingAccount->id;
                        }
                    } else {
                        $customerPayment->receiving_account_id = (int)$request->receiving_account_id;
                    }
                }
            }

            $customerPayment->save();

            // Delete and recreate payment details if provided
            if ($request->has('customer_payment_details')) {
                // Delete old payment details
                $customerPayment->customerPaymentDetails()->delete();

                $accountReceivable = AccountingConfiguration::query()
                    ->where('accounting_category', 'sales')
                    ->where('name', 'receivable_account_id')
                    ->first();

                if (!$accountReceivable) {
                    throw new \Exception('Please select an account for receivables.');
                }

                $transactionNumber = generateTransactionNo();
                $totalAmountReceived = 0;
                $totalOpeningBalance = 0;

                foreach ($request->customer_payment_details as $payment) {
                    // Calculate payment status based on amounts
                    $isPaid = PaymentStatusEnum::PENDING;
                    if ($payment['received_amount'] > 0) {
                        if ($payment['received_amount'] >= $payment['due_amount']) {
                            $isPaid = PaymentStatusEnum::COMPLETED;
                        } else {
                            $isPaid = PaymentStatusEnum::PARTIAL;
                        }
                    }

                    // For cheque payments, set status to pending initially
                    if ($request->payment_method_id === 2 && $request->payment_sub_method == 'cheque') {
                        $isPaid = PaymentStatusEnum::PENDING;
                    }

                    $paymentData = [
                        'sale_invoice_id' => $payment['sale_invoice_id'],
                        'payment_for' => $payment['sale_invoice_id'] === 0 ? 'opening_balance' : 'invoice',
                        'cheque_amount' => $payment['cheque_amount'] ?? 0,
                        'cash_amount' => $payment['cash_amount'] ?? 0,
                        'due_amount' => $payment['due_amount'],
                        'received_amount' => $payment['received_amount'],
                        'is_paid' => $isPaid,
                    ];

                    // CRITICAL: Apply the discount fix for invoice status calculation
                    if($payment['sale_invoice_id'] != 0) {
                        $saleInvoice = SaleInvoice::query()->find($payment['sale_invoice_id']);
                        
                        $totalReceivedForInvoice = CustomerPaymentItem::where('sale_invoice_id', $payment['sale_invoice_id'])
                            ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])
                            ->sum('received_amount') + $payment['received_amount'];
                        
                        // Get total discount amount for this invoice from all customer payments
                        $totalDiscountForInvoice = CustomerPayment::whereHas('customerPaymentDetails', function($query) use ($payment) {
                            $query->where('sale_invoice_id', $payment['sale_invoice_id'])
                                  ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL]);
                        })->sum('discount_amount') + ($request->discount_amount ?? 0);
                        
                        // Include discount amount in the total effective payment
                        $totalEffectivePayment = $totalReceivedForInvoice + $totalDiscountForInvoice;
                        
                        if ($totalEffectivePayment < $saleInvoice->total_amount) {
                            $saleInvoice->status = StatusEnum::Partial->value;
                        } elseif ($totalEffectivePayment >= $saleInvoice->total_amount) {
                            $saleInvoice->status = StatusEnum::Completed->value;
                        }
                        $saleInvoice->save();
                        $this->recordActivity($saleInvoice, 'Status Updated via Payment Edit', EventTypeEnum::UPDATED->value);
                    }

                    if($payment['received_amount'] > 0) {
                        $customerPayment->customerPaymentDetails()->create($paymentData);
                    }

                    // Handle opening balance updates
                    if($payment['sale_invoice_id'] === 0 and isset($payment['payment_reference']) and $payment['payment_reference'] === 'Opening Balance') {
                        if($request->payment_method_id != 2 and $request->payment_sub_method != 'cheque') {
                            $totalOpeningBalance += $payment['received_amount'];
                        }
                    }

                    // Calculate amounts for accounting transactions
                    if ($request->payment_method_id === 2 and $request->payment_sub_method == 'cheque') {
                        if ($request->has('cheques') && sizeof($request->cheques) > 0) {
                            $cheques = collect($request->cheques);
                            foreach ($cheques as $cheque) {
                                if(isset($cheque['status']) and $cheque['status'] === 'cleared') {
                                    $totalAmountReceived += $cheque['cheque_amount'];
                                }
                            }
                        }
                    } else {
                        if($payment['sale_invoice_id'] != 0) {
                            $totalAmountReceived += $payment['received_amount'];
                            if($payment['received_amount'] > 0) {
                                $this->doAccountTransaction(
                                    $accountReceivable->account_id,
                                    $accountReceivable->decrease,
                                    'Sale invoice receivable amount credited (updated)',
                                    $payment['received_amount'],
                                    'customer_payment',
                                    CustomerPayment::class,
                                    $customerPayment->id,
                                    $transactionNumber
                                );
                            }
                        } else {
                            $totalOpeningBalance += $payment['received_amount'];
                        }
                    }
                }

                // Create accounting transactions
                if ($totalAmountReceived > 0) {
                    $this->doAccountTransaction(
                        $customerPayment->receiving_account_id,
                        'debit',
                        'Amount received (updated)',
                        $totalAmountReceived,
                        'customer_payment',
                        CustomerPayment::class,
                        $customerPayment->id,
                        $transactionNumber
                    );
                }

                if($totalOpeningBalance > 0) {
                    $customer = Customer::query()->find($request->customer_id);
                    
                    // Reverse old opening balance effect and apply new one
                    $oldOpeningBalancePayment = $customerPayment->customerPaymentDetails()
                        ->where('payment_for', 'opening_balance')
                        ->sum('received_amount');
                    
                    if($customer->opening_balance >= 0) {
                        $customer->opening_balance += $oldOpeningBalancePayment; // Reverse old
                        $customer->opening_balance -= $totalOpeningBalance; // Apply new
                        $customer->save();
                    }

                    $this->doAccountTransaction(
                        $accountReceivable->account_id,
                        $accountReceivable->decrease,
                        'Opening balance of customer paid (updated)',
                        $totalOpeningBalance,
                        'customer_payment',
                        CustomerPayment::class,
                        $customerPayment->id,
                        $transactionNumber
                    );

                    $this->doAccountTransaction(
                        $customerPayment->receiving_account_id,
                        'debit',
                        'Opening balance received (updated)',
                        $totalOpeningBalance,
                        'customer_payment',
                        CustomerPayment::class,
                        $customerPayment->id,
                        $transactionNumber
                    );
                }
            }

            // Delete and recreate cheques if provided
            if ($request->has('cheques')) {
                // Delete old cheques
                $customerPayment->cheques()->delete();

                if ($request->payment_method_id === 2 and $request->payment_sub_method == 'cheque') {
                    if (sizeof($request->cheques) > 0) {
                        $cheques = collect($request->cheques);
                        foreach ($cheques as $cheque) {
                            $chequeDetails = [
                                'cheque_type' => 'customer',
                                'source_type' => Customer::class,
                                'source_id' => $request->customer_id,
                                'payment_id' => $customerPayment->id,
                                'cheque_name' => $cheque['cheque_name'],
                                'cheque_number' => $cheque['cheque_number'],
                                'bank_id' => $cheque['bank_id'],
                                'cheque_amount' => $cheque['cheque_amount'],
                                'cheque_date' => $cheque['cheque_date'],
                                'is_pdc' => Carbon::parse($cheque['cheque_date'])->gt($customerPayment->payment_date) ? 1 : 0,
                                'status' => $cheque['status'] ?? 'pending',
                            ];

                            $createdCheque = Cheque::query()->create($chequeDetails);
                            $this->recordActivity($createdCheque, 'Cheque Updated', EventTypeEnum::UPDATED->value);
                        }
                    }
                }
            }

            // Record the update activity
            $this->recordActivity($customerPayment, 'Customer Payment Updated', EventTypeEnum::UPDATED->value);

            return $customerPayment->load([
                'customer', 
                'paymentMethod', 
                'customerPaymentDetails.saleInvoice', 
                'receivingAccount',
                'cheques.bank'
            ]);
        }, 'Customer payment updated successfully.', 'Customer payment update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CustomerPayment $customerPayment)
    {
        return $this->doDBTransaction(function () use ($customerPayment) {
            // Delete all related account transactions
            AccountTransaction::where('source_type', CustomerPayment::class)
                ->where('source_id', $customerPayment->id)
                ->delete();
            
            // Delete all related customer payment details
            $customerPayment->customerPaymentDetails()->delete();
            
            // Delete all related cheques
            $customerPayment->cheques()->delete();
            
            // Delete the customer payment
            $customerPayment->delete();
            
            return true;
        }, 'Customer payment deleted successfully.', 'Customer payment deletion failed.');
    }

    public function printCustomerPayments(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $customerPayments = CustomerPayment::query()
                ->with([
                    'customer', 
                    'paymentMethod', 
                    'customerPaymentDetails.saleInvoice.deliveryNoteSaleInvoices', 
                    'bankAccount',
                    'cheques.bank'
                ])
                ->whereIn('id', $request->ids)
                ->latest()
                ->get();
            if ($request->type === 'label') {
                $message = 'Receipt Voucher Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Receipt Voucher Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($customerPayments as $customerPayment) {
                $this->recordActivity($customerPayment, $message, $event);
            }
            return $customerPayments;
        }, 'Customer payments retrieved successfully.', 'Customer payments retrieval failed.');
    }
}
