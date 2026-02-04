<?php

namespace App\Http\Controllers\API\Reporting;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Finance\AccountTransaction;
use App\Models\Finance\Cheque;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\General\Credit;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\SaleInvoice;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SaleReportControllerBackup extends BaseAPIController
{
//    public function customerAccountReport(Request $request)
//    {
//        return $this->doDBTransaction(
//            function () use ($request) {
//                // Filter customer ID if provided, else set it to null for all customers
//                $customerId = $request->filled('customer_id') && $request->customer_id != 'all' ? $request->customer_id : null;
//
//                // Step 1: Calculate Opening Balance (balance up to the 'from_date')
//                $openingBalance = AccountTransaction::query()
//                    ->when($customerId, function ($q) use ($customerId) {
//                        $q->where(function ($query) use ($customerId) {
//                            $query->where('transaction_through', 'customer');
//                        })
//                            ->where('source_id', $customerId);
//                    })
//                    ->when($request->from_date, function ($q) use ($request) {
//                        $q->where('created_at', '<', Carbon::parse($request->from_date)->startOfDay());
//                    })
//                    ->sum('amount');
//
//                // Step 2: Retrieve Transactions within Date Range
//                $accountTransactions = AccountTransaction::query()
//                    ->when($customerId, function ($q) use ($customerId) {
//                        $q->where(function ($query) use ($customerId) {
//                            $query->where('transaction_through', 'sale_invoice')
//                                ->orWhere('transaction_through', 'customer_payment')
//                                ->orWhere('transaction_through', 'general_payment_voucher')
//                                ->orWhere('transaction_through', 'general_receipt_voucher');
//                        })
//                            ->where(function($query) use($customerId) {
//                                // sale_invoices has customer_id
//                                // customer_payments has customer_id
//                                // general_payment_voucher has subject_category=Customers then subject_id will be customer_id
//                                // general_receipt_voucher has subject_category=Customers then subject_id will be customer_id
//                            });
//                    })
//                    ->when($request->from_date, function ($q) use ($request) {
//                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->format('Y-m-d'));
//                    })
//                    ->when($request->to_date, function ($q) use ($request) {
//                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->format('Y-m-d'));
//                    })
//                    ->orderBy('created_at', 'asc')
//                    ->get();
//
//                // Step 3: Create Report with Running Balance
//                $accountReport = [];
//                $runningBalance = $openingBalance;
//
//                foreach ($accountTransactions as $transaction) {
//                    $amount = $transaction->type == 'credit' ? -$transaction->amount : $transaction->amount;
//                    $runningBalance += $amount;
//
//                    $accountReport[] = [
//                        'date' => $transaction->created_at,
//                        'transaction_code' => $transaction->transaction_code,
//                        'document_no' => $transaction->source_id,
//                        'description' => $transaction->description,
//                        'transaction_type' => $transaction->type,
//                        'amount' => $transaction->amount,
//                        'balance' => $runningBalance,
//                    ];
//                }
//
//                return [
//                    'opening_balance' => $openingBalance,
//                    'transactions' => $accountReport,
//                    'closing_balance' => $runningBalance,
//                ];
//            },
//            'Customer Account Report fetched successfully.',
//            'Failed to fetch Customer Account Report.'
//        );
//    }

    public function customerAccountReport(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id'
        ]);
        return $this->doDBTransaction(
            function () use ($request) {
                // Filter customer ID if provided, else set it to null for all customers
                $customerId = $request->filled('customer_id') && $request->customer_id != 'all' ? $request->customer_id : null;
                $customer = Customer::query()->find($customerId);
                $accountReport = [];
                if ($customer->opening_balance > 0) {
                    $accountReport[] = [
                        'date' => $customer->updated_at,
                        'narration' => 'Opening balance',
                        'document_no' => $customer->customer_code,
                        'amount' => $customer->opening_balance
                    ];
                }
                $saleInvoices = SaleInvoice::query()
                    ->where('customer_id', $customerId)
                    ->when($request->from_date, function ($q) use ($request) {
                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay());
                    })
                    ->when($request->to_date, function ($q) use ($request) {
                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay());
                    })
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($saleInvoices as $saleInvoice) {
                    $accountReport[] = [
                        'date' => $saleInvoice->created_at,
                        'narration' => 'Sale invoice added',
                        'document_no' => $saleInvoice->sale_invoice_code,
                        'amount' => $saleInvoice->total_amount,
                    ];
                }

                $customerPayments = CustomerPayment::query()
                    ->where('customer_id', $customerId)
                    ->when($request->from_date, function ($q) use ($request) {
                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay());
                    })
                    ->when($request->to_date, function ($q) use ($request) {
                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay());
                    })
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($customerPayments as $customerPayment) {
                    $accountReport[] = [
                        'date' => $customerPayment->created_at,
                        'narration' => 'Customer payments',
                        'document_no' => $customerPayment->payment_code,
                        'amount' => $customerPayment->total_received,
                    ];
                }

                $generalPaymentVouchers = GeneralPaymentVoucher::query()
                    ->where('subject_category', 'Customers')
                    ->where('subject_id', $customerId)
                    ->when($request->from_date, function ($q) use ($request) {
                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay());
                    })
                    ->when($request->to_date, function ($q) use ($request) {
                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay());
                    })
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($generalPaymentVouchers as $generalPaymentVoucher) {
                    $accountReport[] = [
                        'date' => $generalPaymentVoucher->created_at,
                        'narration' => 'General payment voucher',
                        'document_no' => $generalPaymentVoucher->payment_voucher_code,
                        'amount' => $generalPaymentVoucher->paymentItems->sum('grand_total'),
                    ];
                }

                $generalReceiptVouchers = GeneralReceiptVoucher::query()
                    ->where('subject_category', 'Customers')
                    ->where('subject_id', $customerId)
                    ->when($request->from_date, function ($q) use ($request) {
                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay());
                    })
                    ->when($request->to_date, function ($q) use ($request) {
                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay());
                    })
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($generalReceiptVouchers as $generalReceiptVoucher) {
                    $accountReport[] = [
                        'date' => $generalReceiptVoucher->created_at,
                        'narration' => 'General receipt voucher',
                        'document_no' => $generalReceiptVoucher->receipt_voucher_code,
                        'amount' => $generalReceiptVoucher->paymentItems->sum('grand_total'),
                    ];
                }

//                // Step 1: Calculate Opening Balance (balance up to the 'from_date')
//                $openingBalance = AccountTransaction::query()
//                    ->when($customerId, function ($q) use ($customerId) {
//                        $q->where(function ($query) use ($customerId) {
//                            $query->where('transaction_through', 'customer');
//                        })
//                            ->where('source_id', $customerId);
//                    })
//                    ->when($request->from_date, function ($q) use ($request) {
//                        $q->where('created_at', '<', Carbon::parse($request->from_date)->startOfDay());
//                    })
//                    ->sum('amount');
//
//                // Step 2: Retrieve Transactions within Date Range
//                $accountTransactions = AccountTransaction::query()
//                    ->when($customerId, function ($q) use ($customerId) {
//                        $q->where(function ($query) use ($customerId) {
//                            // For 'sale_invoice' transactions
//                            $query->where(function ($subQuery) use ($customerId) {
//                                $subQuery->where('transaction_through', 'sale_invoice')
//                                    ->whereHas('saleInvoice', function ($q) use ($customerId) {
//                                        $q->where('customer_id', $customerId);
//                                    });
//                            })
//                                // For 'customer_payment' transactions
//                                ->orWhere(function ($subQuery) use ($customerId) {
//                                    $subQuery->where('transaction_through', 'customer_payment')
//                                        ->whereHas('customerPayment', function ($q) use ($customerId) {
//                                            $q->where('customer_id', $customerId);
//                                        });
//                                })
//                                // For 'general_payment_voucher' transactions
//                                ->orWhere(function ($subQuery) use ($customerId) {
//                                    $subQuery->where('transaction_through', 'general_payment_voucher')
//                                        ->whereHas('generalPaymentVoucher', function ($q) use ($customerId) {
//                                            $q->where('subject_category', 'Customers')
//                                                ->where('subject_id', $customerId);
//                                        });
//                                })
//                                // For 'general_receipt_voucher' transactions
//                                ->orWhere(function ($subQuery) use ($customerId) {
//                                    $subQuery->where('transaction_through', 'general_receipt_voucher')
//                                        ->whereHas('generalReceiptVoucher', function ($q) use ($customerId) {
//                                            $q->where('subject_category', 'Customers')
//                                                ->where('subject_id', $customerId);
//                                        });
//                                });
//                        });
//                    })
//                    ->when($request->from_date, function ($q) use ($request) {
//                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay());
//                    })
//                    ->when($request->to_date, function ($q) use ($request) {
//                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay());
//                    })
//                    ->orderBy('created_at', 'asc')
//                    ->get();

                // Step 3: Create Report with Running Balance
                $accountReport = [];
                $runningBalance = $openingBalance;

                foreach ($accountTransactions as $transaction) {
                    $amount = $transaction->type == 'credit' ? -$transaction->amount : $transaction->amount;
                    $runningBalance += $amount;

                    $accountReport[] = [
                        'date' => $transaction->created_at,
                        'transaction_code' => $transaction->transaction_code,
                        'document_no' => $transaction->source_id,
                        'description' => $transaction->description,
                        'transaction_type' => $transaction->type,
                        'amount' => $transaction->amount,
                        'balance' => $runningBalance,
                    ];
                }

                return [
                    'opening_balance' => $openingBalance,
                    'transactions' => $accountReport,
                    'closing_balance' => $runningBalance,
                ];
            },
            'Customer Account Report fetched successfully.',
            'Failed to fetch Customer Account Report.'
        );
    }


//    public function customerStatementReport(Request $request)
//    {
//        $request->validate([
//            'customer_id' => 'required|exists:customers,id'
//        ]);
//
//        return $this->doDBTransaction(
//            function () use ($request) {
//                $customer = Customer::query()->find($request->customer_id);
//                $whereClause = 'customer_id=' . $request->customer_id . ' ';
//
//                if ($request->from_date != '' && $request->to_date != '') {
//                    $whereClause .= " AND created_at BETWEEN '" . Carbon::parse($request->from_date)->format('Y-m-d') . "' AND '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
//                } else if ($request->from_date != '') {
//                    $whereClause .= " AND created_at > '" . Carbon::parse($request->from_date)->format('Y-m-d') . "'";
//                } else if ($request->to_date != '') {
//                    $whereClause .= " AND created_at < '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
//                }
//
//                $saleInvoices = SaleInvoice::query()
//                    ->whereRaw($whereClause)
//                    ->get();
//
//                $accountReport = [];
//                foreach ($saleInvoices as $invoice) {
//                    $accountReport[] = [
//                        'customer' => $invoice->customer,
//                        'sale_invoice_code' => $invoice->sale_invoice_code,
//                        'invoice_date' => $invoice->invoice_date,
//                        'invoice_type' => $invoice->is_credit_invoice == 1 ? 'Credit' : 'Cash',
//                        'due_date' => $invoice->due_date,
//                        'payment_reference' => $invoice->payment_reference,
//                        'total_amount' => $invoice->total_amount,
//                        'received_amount' => $invoice->customerPayments->sum('received_amount'),
//                        'due_amount' => $invoice->total_amount - $invoice->customerPayments->sum('received_amount'),
//                        'created_at' => $invoice->created_at,
//                    ];
//                }
//
//                if ($customer->opening_balance > 0) {
//                    $accountReport[] = [
//                        'customer' => $customer,
//                        'sale_invoice_code' => '',
//                        'invoice_date' => '',
//                        'invoice_type' => '',
//                        'due_date' => '',
//                        'payment_reference' => 'Opening Balance',
//                        'total_amount' => $customer->opening_balance,
//                        'received_amount' => 0,
//                        'due_amount' => $customer->opening_balance,
//                        'created_at' => $customer->updated_at
//                    ];
//                }
//
//                // Sort the account report by created_at
//                usort($accountReport, function ($a, $b) {
//                    return $a['created_at'] <=> $b['created_at'];
//                });
//
//                $chequePending = Cheque::query()
//                    ->whereIn('status', ['pending', 'bounced', 'returned', 'cancelled'])
//                    ->where('cheque_type', 'customer')
//                    ->where('source_id', $customer->id)
//                    ->get();
//
//                return [
//                    'cheques' => $chequePending,
//                    'statement' => $accountReport
//                ];
//            },
//            'Customer Account Report fetched successfully.',
//            'Failed to fetch Customer Account Report.'
//        );
//    }

    public function customerStatementReport(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $customer = Customer::query()->find($request->customer_id);
                $whereClause = 'customer_id=' . $request->customer_id . ' ';

                if ($request->from_date != '' && $request->to_date != '') {
                    $whereClause .= " AND created_at BETWEEN '" . Carbon::parse($request->from_date)->format('Y-m-d') . "' AND '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
                } else if ($request->from_date != '') {
                    $whereClause .= " AND created_at > '" . Carbon::parse($request->from_date)->format('Y-m-d') . "'";
                } else if ($request->to_date != '') {
                    $whereClause .= " AND created_at < '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
                }

                $saleInvoices = SaleInvoice::query()
                    ->whereRaw($whereClause)
                    ->get();

                $accountReport = [];
                foreach ($saleInvoices as $invoice) {
                    $accountReport[] = [
                        'customer' => $invoice->customer,
                        'sale_invoice_code' => $invoice->sale_invoice_code,
                        'invoice_date' => $invoice->invoice_date,
                        'invoice_type' => $invoice->is_credit_invoice == 1 ? 'Credit' : 'Cash',
                        'due_date' => $invoice->due_date,
                        'payment_reference' => $invoice->payment_reference,
                        'total_amount' => $invoice->total_amount,
                        'received_amount' => $invoice->customerPayments->sum('received_amount'),
                        'due_amount' => $invoice->total_amount - $invoice->customerPayments->sum('received_amount'),
                        'created_at' => $invoice->created_at,
                    ];
                }

                if ($customer->opening_balance > 0) {
                    $accountReport[] = [
                        'customer' => $customer,
                        'sale_invoice_code' => '',
                        'invoice_date' => '',
                        'invoice_type' => '',
                        'due_date' => '',
                        'payment_reference' => 'Opening Balance',
                        'total_amount' => $customer->opening_balance,
                        'received_amount' => 0,
                        'due_amount' => $customer->opening_balance,
                        'created_at' => $customer->updated_at
                    ];
                }

                // Sort the account report by created_at in ascending order
                usort($accountReport, function ($a, $b) {
                    return $a['created_at'] <=> $b['created_at'];
                });

                // Calculate cumulative due_amount starting from the top (oldest entry)
                $cumulativeDueAmount = 0;
                foreach ($accountReport as &$entry) {
                    $cumulativeDueAmount += $entry['due_amount'];
                    $entry['due_amount'] = $cumulativeDueAmount;
                }

                $chequePending = Cheque::query()
                    ->whereIn('status', ['pending', 'bounced', 'returned', 'cancelled'])
                    ->where('cheque_type', 'customer')
                    ->where('source_id', $customer->id)
                    ->get();

                return [
                    'cheques' => $chequePending,
                    'statement' => $accountReport
                ];
            },
            'Customer Account Report fetched successfully.',
            'Failed to fetch Customer Account Report.'
        );
    }

}
