<?php

namespace App\Http\Controllers\API\Reporting;

use App\Enums\PaymentStatusEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Cheque;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\Sale\CreditNoteSaleInvoice;
use App\Models\Sale\CreditNote;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\SaleInvoice;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SaleReportController extends BaseAPIController
{
    // public function customerAccountReport(Request $request)
    // {
    //     $request->validate([
    //         'customer_id' => 'required|exists:customers,id'
    //     ]);

    //     return $this->doDBTransaction(
    //         function () use ($request) {
    //             $customerId = $request->filled('customer_id') && $request->customer_id !== 'all'
    //                 ? $request->customer_id
    //                 : null;

    //             $customer = Customer::findOrFail($customerId);

    //             $accountReport = [];

    //             // Add opening balance
    //             $openingBalance = $customer->opening_balance > 0 ? $customer->opening_balance : 0;

    //             $customerPayments = CustomerPayment::query()
    //                 ->when($customer, function ($query) use ($customer) {
    //                     $query->where('customer_id', $customer->id);
    //                 })->get();

    //             $totalOpeningBalancePaid = 0;
    //             foreach($customerPayments as $customerPayment) {
    //                 $totalOpeningBalancePaid += $customerPayment->customerPaymentDetails->where('is_paid', 1)->where('payment_for', 'opening_balance')->sum('received_amount');
    //             }

    //             $accountReport[] = [
    //                 'type' => 'Opening',
    //                 'date' => $customer->created_at,
    //                 'narration' => 'Opening Balance',
    //                 'document_no' => $customer->customer_code,
    //                 'amount' => $openingBalance+$totalOpeningBalancePaid,
    //                 'debit' => $openingBalance+$totalOpeningBalancePaid,
    //                 'credit' => 0,
    //             ];

    //             // Sale Invoices
    //             $saleInvoices = SaleInvoice::where('customer_id', $customerId)
    //                 ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
    //                 ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
    //                 ->orderBy('created_at', 'asc')
    //                 ->get();

    //             foreach ($saleInvoices as $saleInvoice) {
    //                 if ($saleInvoice->total_amount > 0) {
    //                     $accountReport[] = [
    //                         'type' => 'Invoice',
    //                         'date' => $saleInvoice->created_at,
    //                         'narration' => 'Sale Invoice aded',
    //                         'document_no' => $saleInvoice->sale_invoice_code,
    //                         'amount' => $saleInvoice->total_amount,
    //                         'debit' => $saleInvoice->total_amount,
    //                         'credit' => 0,
    //                     ];
    //                 }
    //             }

    //             // Credit Notes (Product Returns)
    //             $creditNotes = CreditNote::where('customer_id', $customerId)
    //                 ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
    //                 ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
    //                 ->orderBy('created_at', 'asc')
    //                 ->get();

    //             foreach ($creditNotes as $creditNote) {
    //                 $totalCost = $creditNote->creditNoteItems->sum('total_cost');
    //                 if ($totalCost > 0) {
    //                     $accountReport[] = [
    //                         'type' => 'Credit Note',
    //                         'date' => $creditNote->created_at,
    //                         'narration' => 'Product Return (Credit Note)',
    //                         'document_no' => $creditNote->credit_note_code,
    //                         'amount' => $totalCost,
    //                         'debit' => 0,
    //                         'credit' => $totalCost,
    //                     ];
    //                 }
    //             }

    //             // Customer Payments
    //             $customerPayments = CustomerPayment::where('customer_id', $customerId)
    //                 ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
    //                 ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
    //                 ->orderBy('created_at', 'asc')
    //                 ->get();

    //             foreach ($customerPayments as $customerPayment) {
    //                 $totalReceived = $customerPayment->customerPaymentDetails->where('is_paid', 1)->sum('received_amount');
    //                 if ($totalReceived > 0) {
    //                     $accountReport[] = [
    //                         'type' => 'Payment',
    //                         'date' => $customerPayment->created_at,
    //                         'narration' => 'Customer Payment received',
    //                         'document_no' => $customerPayment->payment_code,
    //                         'amount' => $totalReceived,
    //                         'debit' => 0,
    //                         'credit' => $totalReceived,
    //                     ];
    //                 }
    //             }

    //             // General Payment Vouchers
    //             $generalPaymentVouchers = GeneralPaymentVoucher::where('subject_category', 'Customers')
    //                 ->where('subject_id', $customerId)
    //                 ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
    //                 ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
    //                 ->orderBy('created_at', 'asc')
    //                 ->get();

    //             foreach ($generalPaymentVouchers as $voucher) {
    //                 $amount = $voucher->paymentItems->sum('grand_total');
    //                 if ($amount > 0) {
    //                     $accountReport[] = [
    //                         'type'=> 'GPV',
    //                         'date' => $voucher->created_at,
    //                         'narration' => 'General Payment Voucher added',
    //                         'document_no' => $voucher->payment_voucher_code,
    //                         'amount' => $amount,
    //                         'debit' => $amount,
    //                         'credit' => 0,
    //                     ];
    //                 }
    //             }

    //             // General Receipt Vouchers
    //             $generalReceiptVouchers = GeneralReceiptVoucher::where('subject_category', 'Customers')
    //                 ->where('subject_id', $customerId)
    //                 ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
    //                 ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
    //                 ->orderBy('created_at', 'asc')
    //                 ->get();

    //             foreach ($generalReceiptVouchers as $voucher) {
    //                 $amount = $voucher->paymentItems->sum('grand_total');
    //                 if ($amount > 0) {
    //                     $accountReport[] = [
    //                         'type' => 'GRV',
    //                         'date' => $voucher->created_at,
    //                         'narration' => 'General Receipt Voucher added',
    //                         'document_no' => $voucher->receipt_voucher_code,
    //                         'amount' => $amount,
    //                         'debit' => 0,
    //                         'credit' => $amount,
    //                     ];
    //                 }
    //             }

    //             // Calculate total debit and credit
    //             $totalDebit = collect($accountReport)->sum('debit');
    //             $totalCredit = collect($accountReport)->sum('credit');

    //             $closingBalance = $totalDebit - $totalCredit;

    //             // Add closing balance entry at the top
    //             array_unshift($accountReport, [
    //                 'type' => 'Closing',
    //                 'date' => now(),
    //                 'narration' => 'Closing Amount',
    //                 'document_no' => '',
    //                 'amount' => $closingBalance,
    //                 'debit' => $closingBalance > 0 ? $closingBalance : 0,
    //                 'credit' => $closingBalance < 0 ? abs($closingBalance) : 0
    //             ]);

    //             // Sort by date descending
    //             usort($accountReport, fn($a, $b) => ($b['date'] ?? now()) <=> ($a['date'] ?? now()));

    //             $runningBalance = 0;
    //             foreach ($accountReport as &$entry) {
    //                 $debit = $entry['debit'] ?? 0;
    //                 $credit = $entry['credit'] ?? 0;

    //                 $runningBalance += ($debit - $credit);

    //                 $entry['balance'] = $runningBalance;
    //             }
    //             unset($entry); // avoid reference leak
    //             return $accountReport;
    //         },
    //         'Customer Account Report fetched successfully.',
    //         'Failed to fetch Customer Account Report.'
    //     );
    // }

    public function customerAccountReport(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $customerId = $request->filled('customer_id') && $request->customer_id !== 'all'
                    ? $request->customer_id
                    : null;

                $customer = Customer::query()->findOrFail($customerId);

                $accountReport = [];

                // Add opening balance
                $openingBalance = $customer->opening_balance > 0 ? $customer->opening_balance : 0;

                $customerPayments = CustomerPayment::query()
                    ->when($customer, function ($query) use ($customer) {
                        $query->where('customer_id', $customer->id);
                    })
                    ->get();

                $totalOpeningBalancePaid = 0;
                foreach($customerPayments as $customerPayment) {
                    $totalOpeningBalancePaid += $customerPayment->customerPaymentDetails
                        ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])
                        ->where('payment_for', 'opening_balance')
                        ->sum('received_amount');
                }

                $accountReport[] = [
                    'type' => 'Opening',
                    'date' => $customer->created_at,
                    'narration' => 'Opening Balance',
                    'document_no' => $customer->customer_code,
                    'amount' => $openingBalance + $totalOpeningBalancePaid,
                    'debit' => $openingBalance + $totalOpeningBalancePaid,
                    'credit' => 0,
                ];

                // Sale Invoices
                $saleInvoices = SaleInvoice::query()
                    ->when($customer, function ($query) use ($customer) {
                        $query->where('customer_id', $customer->id);
                    })
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($saleInvoices as $saleInvoice) {
                    if ($saleInvoice->total_amount > 0) {
                        $accountReport[] = [
                            'type' => 'Invoice',
                            'date' => $saleInvoice->created_at,
                            'narration' => 'Sale Invoice added',
                            'document_no' => $saleInvoice->sale_invoice_code,
                            'amount' => $saleInvoice->total_amount,
                            'debit' => $saleInvoice->total_amount,
                            'credit' => 0,
                        ];
                    }
                }

                // Credit Notes (Product Returns)
                $creditNotes = CreditNote::query()
                    ->where('customer_id', $customerId)
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($creditNotes as $creditNote) {
                    $totalCost = $creditNote->creditNoteItems->sum('total_cost');
                    if ($totalCost > 0) {
                        $accountReport[] = [
                            'type' => 'Credit Note',
                            'date' => $creditNote->created_at,
                            'narration' => 'Product Return (Credit Note)',
                            'document_no' => $creditNote->credit_note_code,
                            'amount' => $totalCost,
                            'debit' => 0,
                            'credit' => $totalCost,
                        ];
                    }
                }

                // Customer Payments
                $customerPayments = CustomerPayment::query()
                    ->where('customer_id', $customerId)
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($customerPayments as $customerPayment) {
                    $totalReceived = $customerPayment->customerPaymentDetails
                        ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])
                        ->sum('received_amount');
                    if ($totalReceived > 0) {
                        $accountReport[] = [
                            'type' => 'Payment',
                            'date' => $customerPayment->created_at,
                            'narration' => 'Customer Payment received',
                            'document_no' => $customerPayment->payment_code,
                            'amount' => $totalReceived,
                            'debit' => 0,
                            'credit' => $totalReceived,
                        ];
                    }
                }

                // General Payment Vouchers
                $generalPaymentVouchers = GeneralPaymentVoucher::where('subject_category', 'Customers')
                    ->where('subject_id', $customerId)
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($generalPaymentVouchers as $voucher) {
                    $amount = $voucher->paymentItems->sum('grand_total');
                    if ($amount > 0) {
                        $accountReport[] = [
                            'type'=> 'GPV',
                            'date' => $voucher->created_at,
                            'narration' => 'General Payment Voucher added',
                            'document_no' => $voucher->payment_voucher_code,
                            'amount' => $amount,
                            'debit' => $amount,
                            'credit' => 0,
                        ];
                    }
                }

                // General Receipt Vouchers
                $generalReceiptVouchers = GeneralReceiptVoucher::where('subject_category', 'Customers')
                    ->where('subject_id', $customerId)
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($generalReceiptVouchers as $voucher) {
                    $amount = $voucher->paymentItems->sum('grand_total');
                    if ($amount > 0) {
                        $accountReport[] = [
                            'type' => 'GRV',
                            'date' => $voucher->created_at,
                            'narration' => 'General Receipt Voucher added',
                            'document_no' => $voucher->receipt_voucher_code,
                            'amount' => $amount,
                            'debit' => 0,
                            'credit' => $amount,
                        ];
                    }
                }

                // Sort by date ascending
                usort($accountReport, fn($a, $b) => ($a['date'] ?? now()) <=> ($b['date'] ?? now()));

                // Calculate running balance
                $runningBalance = 0;
                foreach ($accountReport as &$entry) {
                    $debit = $entry['debit'] ?? 0;
                    $credit = $entry['credit'] ?? 0;
                    $runningBalance += ($debit - $credit);
                    $entry['balance'] = $runningBalance;
                }
                unset($entry);

                // Add closing balance at the end
                $accountReport[] = [
                    'type' => 'Closing',
                    'date' => now(),
                    'narration' => 'Closing Amount',
                    'document_no' => '',
                    'amount' => $runningBalance,
                    'debit' => $runningBalance > 0 ? $runningBalance : 0,
                    'credit' => $runningBalance < 0 ? abs($runningBalance) : 0,
                    'balance' => $runningBalance
                ];

                return $accountReport;
            },
            'Customer Account Report fetched successfully.',
            'Failed to fetch Customer Account Report.'
        );
    }



    public function customerStatementReport(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $customer = Customer::query()->find($request->customer_id);
                $whereClause = '1=1 ';
                if (isset($request->customer_id) and $request->customer_id != 'all') {
                    $whereClause .= ' and customer_id=' . $request->customer_id . ' ';
                }
                if ($request->from_date != '' && $request->to_date != '') {
                    $whereClause .= " AND created_at BETWEEN '" . Carbon::parse($request->from_date)->startOfDay() . "' AND '" . Carbon::parse($request->to_date)->endOfDay() . "'";
                } else if ($request->from_date != '') {
                    $whereClause .= " AND created_at >= '" . Carbon::parse($request->from_date)->startOfDay() . "'";
                } else if ($request->to_date != '') {
                    $whereClause .= " AND created_at <= '" . Carbon::parse($request->to_date)->endOfDay() . "'";
                }

                $saleInvoices = SaleInvoice::query()
                    ->whereRaw($whereClause)
                    ->get();

                $accountReport = [];
                foreach ($saleInvoices as $invoice) {
                    $creditNote = CreditNoteSaleInvoice::query()->where('sale_invoice_id', $invoice->id)->get();
                    $returned = $creditNote->sum('returning_amount') + $creditNote->sum('tax_amount');
                  	$receivedAmount = $invoice->customerPayments
                        ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])
                        ->sum('received_amount');
                    
                    // Include discount amount in the calculation
                    $discountAmount = $invoice->customerPayments
                        ->whereIn('is_paid', [PaymentStatusEnum::COMPLETED, PaymentStatusEnum::PARTIAL])
                        ->sum(function($payment) {
                            return $payment->customerPayment ? $payment->customerPayment->discount_amount : 0;
                        });
                    
                  	if($receivedAmount >0 and $receivedAmount>$returned) {
                      $amount = $receivedAmount - $returned;
                      $dueAmount = $invoice->total_amount - $amount - $discountAmount;
                    } else {
                      $dueAmount = $invoice->total_amount - $receivedAmount - $returned - $discountAmount;
                    }
                    //dd($dueAmount);
                  //if($returned>0)
				//	dd([
                  //  	"Invoice Amount" => $invoice->total_amount,
                  //    	"Received Amount" => $receivedAmount,
                  //    	"Returned Amount" => $returned,
                  //    	"Due Amount" => $dueAmount
                  //  ]);

                  if ($dueAmount > 0) {
                        $accountReport[] = [
                            'customer_id' => $invoice->customer_id,
                            'sale_invoice_code' => $invoice->sale_invoice_code,
                            'invoice_date' => $invoice->invoice_date,
                            'invoice_type' => $invoice->is_credit_invoice == 1 ? 'Credit' : 'Cash',
                            'due_date' => $invoice->due_date,
                            'payment_reference' => $invoice->payment_reference,
                            'total_amount' => $invoice->total_amount,
                            'number_of_days' => Carbon::parse($invoice->created_at)->diffInDays(Carbon::now()),
                            'returned_amount' => $returned,
                            'received_amount' => $receivedAmount,
                            'discount_amount' => $discountAmount,
                            'balance' => $invoice->total_amount - $receivedAmount - $returned - $discountAmount,
                            'due_amount' => $invoice->total_amount - $receivedAmount - $returned - $discountAmount,
                            'created_at' => $invoice->created_at,
                        ];
                    }
                }

                if ($customer->opening_balance > 0) {
                    $accountReport[] = [
                        //'customer' => $customer,
                        'sale_invoice_code' => '',
                        'invoice_date' => '',
                        'invoice_type' => '',
                        'due_date' => '',
                        'payment_reference' => 'Opening Balance',
                        'total_amount' => $customer->opening_balance,
                        'number_of_days' => Carbon::parse($customer->created_at)->diffInDays(Carbon::now()),
                        'returned_amount' => 0,
                        'received_amount' => 0,
                        'balance' => $customer->opening_balance,
                        'due_amount' => $customer->opening_balance,
                        'created_at' => $customer->updated_at
                    ];
                }

                // Sort the account report by created_at in ascending order
                usort($accountReport, function ($a, $b) {
                    return $a['created_at'] <=> $b['created_at'];
                });

              $agingBuckets = [
                  '0_30' => 0,
                  '31_60' => 0,
                  '61_90' => 0,
                  '91_120' => 0,
                  'over_120' => 0,
                //   'over_150' => 0,
              ];

              $today = Carbon::today()->startOfDay();

              foreach ($accountReport as $entry) {
                    $createdAt = Carbon::parse($entry['created_at'])->endOfDay();
                    $daysPastDue = $createdAt->diffInDays($today, false); // false to get negative if due_date is in future

                    if ($daysPastDue <= 30) {
                        $agingBuckets['0_30'] += $entry['due_amount'];
                    } elseif ($daysPastDue <= 60) {
                        $agingBuckets['31_60'] += $entry['due_amount'];
                    } elseif ($daysPastDue <= 90) {
                        $agingBuckets['61_90'] += $entry['due_amount'];
                    } elseif ($daysPastDue <= 120) {
                        $agingBuckets['91_120'] += $entry['due_amount'];
                    } else {
                        $agingBuckets['over_120'] += $entry['due_amount'];
                    }
              }

              //return $accountReport;
                // Calculate cumulative due_amount starting from the top (oldest entry)
                //$cumulativeDueAmount = 0;
                //foreach ($accountReport as &$entry) {
                //    $cumulativeDueAmount += $entry['due_amount'];
                //    $entry['due_amount'] = $cumulativeDueAmount;
                //}

                $cumulativeDueAmount = 0;
                foreach ($accountReport as &$entry) {
                    $cumulativeDueAmount += $entry['due_amount'];
                    $entry['due_amount'] = $cumulativeDueAmount;
                }

                $chequePending = Cheque::query()
                    ->whereIn('status', ['pending'])
                    ->where('cheque_type', 'customer')
                    ->where('source_id', $customer->id)
                    ->get();

                return [
                    'cheques' => $chequePending,
                    'statement' => $accountReport,
                    'aging' => [
                        '0 - 30 Days' => number_format($agingBuckets['0_30'], 2),
                        '31 - 60 Days' => number_format($agingBuckets['31_60'], 2),
                        '61 - 90 Days' => number_format($agingBuckets['61_90'], 2),
                        '91 - 120 Days' => number_format($agingBuckets['91_120'], 2),
                        'Over 120 Days' => number_format($agingBuckets['over_120'], 2),
                    ]
                ];
            },
            'Customer Account Report fetched successfully.',
            'Failed to fetch Customer Account Report.'
        );
    }

    public function getSalesReport(Request $request)
    {
        $request->validate([
            'report_by' => 'required|in:sale-by-salesperson,sale-by-customer,sale-by-week,sale-by-month,sale-by-year,sale-by-item,sale-by-category',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $reportBy = $request->report_by;
                $whereClause = '1=1 ';

                if ($request->from_date != '' && $request->to_date != '') {
                    $whereClause .= " AND created_at BETWEEN '" . Carbon::parse($request->from_date)->format('Y-m-d') . "' AND '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
                } else if ($request->from_date != '') {
                    $whereClause .= " AND created_at > '" . Carbon::parse($request->from_date)->format('Y-m-d') . "'";
                } else if ($request->to_date != '') {
                    $whereClause .= " AND created_at < '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
                }

                $report = [];

                switch ($reportBy) {
                    case 'sale-by-week':
                    case 'sale-by-month':
                    case 'sale-by-year':
                        $salesReport = SaleInvoice::query()
                            ->whereRaw($whereClause)
                            ->get();

                        $reportData = [];
                        $columns = [
                            ["headerName" => 'Customer', "field" => 'customer', "resizable" => true, "resizable" => true, "minWidth" => 150],
                        ];

                        foreach ($salesReport as $sale) {
                            $key = match ($reportBy) {
                                'sale-by-week' => 'Week_' . $sale->created_at->weekOfYear . '_' . $sale->created_at->year,
                                'sale-by-month' => $sale->created_at->format('F') . '_' . $sale->created_at->year,
                                'sale-by-year' => 'Year_' . $sale->created_at->year,
                            };

                            $headerName = match ($reportBy) {
                                'sale-by-week' => 'Week ' . $sale->created_at->weekOfYear . ' ' . $sale->created_at->year,
                                'sale-by-month' => $sale->created_at->format('F') . ' ' . $sale->created_at->year,
                                'sale-by-year' => 'Year ' . $sale->created_at->year,
                            };

                            $columns[] = ["headerName" => $headerName, "field" => $key, "resizable" => true, "minWidth" => 150];

                            if (!isset($reportData[$sale->customer_id])) {
                                $reportData[$sale->customer_id] = ['customer' => $sale->customer->name . ' (' . $sale->customer->customer_code . ')'];
                            }

                            if (!isset($reportData[$sale->customer_id][$key])) {
                                $reportData[$sale->customer_id][$key] = 0;
                            }

                            $reportData[$sale->customer_id][$key] += $sale->total_amount;
                        }

                        $report = [
                            'columns' => array_values(array_unique($columns, SORT_REGULAR)),
                            'data' => $reportData,
                        ];
                        break;
                    case 'sale-by-salesperson':
                        $salesReport = SaleInvoice::query()
                            ->whereNotNull('salesman_id')
                            ->whereRaw($whereClause)
                            ->when($request->salesperson_id, function ($q) use ($request) {
                                $q->where('salesman_id', $request->salesperson_id);
                            })
                            ->get();

                        $reportData = [];
                        foreach ($salesReport as $sale) {
                            if (!isset($reportData[$sale->customer_id])) {
                                $reportData[$sale->customer_id] = [
                                    'customer' => $sale->customer->name . ' (' . $sale->customer->customer_code . ')',
                                    'no_of_deals' => 0,
                                    'total_amount' => 0,
                                ];
                            }
                            $reportData[$sale->customer_id]['no_of_deals']++;
                            $reportData[$sale->customer_id]['total_amount'] += $sale->total_amount;
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Customer', "field" => 'customer', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'No of Deals', "field" => 'no_of_deals', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => $reportData,
                        ];
                        break;

                    case 'sale-by-customer':
                        $salesReport = SaleInvoice::query()
                            ->whereNotNull('customer_id')
                            ->whereRaw($whereClause)
                            ->when($request->customer_id, function ($q) use ($request) {
                                $q->where('customer_id', $request->customer_id);
                            })
                            ->get();

                        $reportData = [];
                        foreach ($salesReport as $sale) {
                            if (!isset($reportData[$sale->sale_invoice_code])) {
                                $reportData[$sale->sale_invoice_code] = [
                                    'invoice' => $sale->sale_invoice_code,
                                    'salesperson' => $sale->salesman->name . ' (' . $sale->salesman->employee->employee_code . ')',
                                    'total_amount' => 0,
                                    'created_at' => $sale->created_at->format('Y-m-d'),
                                ];
                            }
                            $reportData[$sale->sale_invoice_code]['total_amount'] += $sale->total_amount;
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Created At', "field" => 'created_at', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Invoice', "field" => 'invoice', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Salesperson', "field" => 'salesperson', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => $reportData,
                        ];
                        break;
                    case 'sale-by-item':
                        $salesReport = SaleInvoice::query()
                            ->whereRaw($whereClause)
                            ->get();

                        $reportData = [];

                        foreach ($salesReport as $sale) {
                            $saleInvoiceDeliveryNotes = $sale->deliveryNoteSaleInvoices;

                            foreach ($saleInvoiceDeliveryNotes as $saleInvoiceDeliveryNote) {
                                $deliveryNote = $saleInvoiceDeliveryNote->deliveryNote;
                                foreach ($deliveryNote->deliveryNoteItems as $item) {
                                    if (!isset($reportData[$item->product_assembly_id])) {
                                        $reportData[$item->product_assembly_id] = [
                                            'product_assembly' => $item->productAssembly ? $item->productAssembly->formula_name . ' (' . $item->productAssembly->colorCode->name . ')' : 'Unknown',
                                            'total_quantity' => 0,
                                            'total_amount' => 0,
                                        ];
                                    }
                                    $reportData[$item->product_assembly_id]['total_quantity'] += $item->delivered_quantity;
                                    $reportData[$item->product_assembly_id]['total_amount'] += $item->grand_total;
                                }
                            }
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Product Assembly', "field" => 'product_assembly', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Quantity', "field" => 'total_quantity', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => $reportData,
                        ];
                        break;

                    case 'sale-by-category':
                        $salesReport = SaleInvoice::query()
                            ->whereRaw($whereClause)
                            ->get();

                        $reportData = [];

                        foreach ($salesReport as $sale) {
                            $saleInvoiceDeliveryNotes = $sale->deliveryNoteSaleInvoices;

                            foreach ($saleInvoiceDeliveryNotes as $saleInvoiceDeliveryNote) {
                                $deliveryNote = $saleInvoiceDeliveryNote->deliveryNote;
                                foreach ($deliveryNote->deliveryNoteItems as $item) {
                                    if (!isset($reportData[$item->productAssembly ? $item->productAssembly->category_id : 'unknown'])) {
                                        $reportData[$item->productAssembly ? $item->productAssembly->category_id : 'unknown'] = [
                                            'category' => $item->productAssembly ? $item->productAssembly->category->name : 'Unknown',
                                            'total_quantity' => 0,
                                            'total_amount' => 0,
                                        ];
                                    }
                                    $reportData[$item->productAssembly ? $item->productAssembly->category_id : 'unknown']['total_quantity'] += $item->delivered_quantity;
                                    $reportData[$item->productAssembly ? $item->productAssembly->category_id : 'unknown']['total_amount'] += $item->grand_total;
                                }
                            }
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Product Category', "field" => 'category', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Quantity', "field" => 'total_quantity', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => $reportData,
                        ];
                        break;

                    default:
                        break;
                }

                return $report;
            },
            'Sales Report fetched successfully.',
            'Failed to fetch Sales Report.'
        );
    }
}
