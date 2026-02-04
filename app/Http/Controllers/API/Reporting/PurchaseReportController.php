<?php

namespace App\Http\Controllers\API\Reporting;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Finance\Cheque;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\Purchase\DebitNote;
use App\Models\Purchase\DebitNoteVendorBill;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PurchaseReportController extends BaseAPIController
{
    public function vendorAccountReport(Request $request)
    {
        $request->validate([
            'vendor_id' => 'required|exists:vendors,id'
        ]);
        return $this->doDBTransaction(
            function () use ($request) {
                $vendorId = $request->filled('vendor_id') && $request->vendor_id !== 'all'
                    ? $request->vendor_id
                    : null;
                $vendor = Vendor::query()->findOrFail($vendorId);

                $accountReport = [];

                // Add opening balance
                $openingBalance = $vendor->opening_balance > 0 ? $vendor->opening_balance : 0;


                $vendorPayments = VendorPayment::query()
                    ->when($vendor, function ($query) use ($vendor) {
                        $query->where('vendor_id', $vendor->id);
                    })
                    ->get();

                $totalOpeningBalancePaid = 0;
                foreach($vendorPayments as $vendorPayment) {
                    $totalOpeningBalancePaid += $vendorPayment->vendorBillPaymentDetails->where('is_paid', 1)->where('payment_for', 'opening_balance')->sum('paid_amount');
                }

                $accountReport[] = [
                    'type' => 'Opening',
                    'date' => $vendor->created_at,
                    'narration' => 'Opening Balance',
                    'document_no' => $vendor->vendor_number,
                    'amount' => $openingBalance + $totalOpeningBalancePaid,
                    'debit' => $openingBalance + $totalOpeningBalancePaid,
                    'credit' => 0,
                ];

                // Vendor Bills
                $vendorBills = VendorBill::query()
                    ->when($vendorId, function ($query) use ($vendorId) {
                        $query->where('vendor_id', $vendorId);
                    })
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($vendorBills as $vendorBill) {
                    if ($vendorBill->bill_amount > 0) {
                        $accountReport[] = [
                            'type' => 'Bill',
                            'date' => $vendorBill->created_at,
                            'narration' => 'Vendor bill added',
                            'document_no' => $vendorBill->bill_number,
                            'amount' => $vendorBill->bill_amount,
                            'debit' => $vendorBill->bill_amount,
                            'credit' => 0,
                        ];
                    }
                }

                // Debit Notes (Product Returns)
                $debitNotes = DebitNote::query()
                    ->where('vendor_id', $vendorId)
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

                foreach ($debitNotes as $debitNote) {
                    $totalCost = $debitNote->debitNoteItems->sum('grand_total');
                    if ($totalCost > 0) {
                        $accountReport[] = [
                            'type' => 'Debit Note',
                            'date' => $debitNote->created_at,
                            'narration' => 'Product Return (Debit Note)',
                            'document_no' => $debitNote->debit_note_code,
                            'amount' => $totalCost,
                            'debit' => 0,
                            'credit' => $totalCost,
                        ];
                    }
                }

                // Vendor Payments
                $vendorPayments = VendorPayment::query()
                    ->where('vendor_id', $vendorId)
                    ->when($request->from_date, fn($q) => $q->where('created_at', '>=', Carbon::parse($request->from_date)->startOfDay()))
                    ->when($request->to_date, fn($q) => $q->where('created_at', '<=', Carbon::parse($request->to_date)->endOfDay()))
                    ->orderBy('created_at', 'asc')
                    ->get();

//                dd($vendorPayments);

                foreach ($vendorPayments as $vendorPayment) {
                    $totalPaid = $vendorPayment->vendorBillPaymentDetails->where('is_paid', 1)->sum('paid_amount');
                    if ($totalPaid > 0) {
                        $accountReport[] = [
                            'type' => 'Payment',
                            'date' => $vendorPayment->created_at,
                            'narration' => 'Payment given to the vendor',
                            'document_no' => $vendorPayment->payment_code,
                            'amount' => $totalPaid,
                            'debit' => 0,
                            'credit' => $totalPaid,
                        ];
                    }
                }

                // General Payment Vouchers
                $generalPaymentVouchers = GeneralPaymentVoucher::query()
                    ->where('subject_category', 'Vendors')
                    ->where('subject_id', $vendorId)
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
                $generalReceiptVouchers = GeneralReceiptVoucher::query()
                    ->where('subject_category', 'Vendors')
                    ->where('subject_id', $vendorId)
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
            'Vendor Account Report fetched successfully.',
            'Failed to fetch Vendor Account Report.'
        );
    }

    public function vendorStatementReport(Request $request)
    {
        $request->validate([
            'vendor_id' => 'required|exists:vendors,id'
        ]);
        return $this->doDBTransaction(
            function () use ($request) {
                $vendor = Vendor::query()->find($request->vendor_id);
                $whereVendorClaus = '1=1 ';
                if (isset($request->vendor_id) and $request->vendor_id != 'all') {
                    $whereVendorClaus .= ' AND vendor_id=' . $request->vendor_id;
                }
                if ($request->from_date != '' && $request->to_date != '') {
                    $whereVendorClaus .= " AND created_at BETWEEN '" . Carbon::parse($request->from_date)->format('Y-m-d') . "' AND '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
                } else if ($request->from_date != '') {
                    $whereVendorClaus .= " AND created_at > '" . Carbon::parse($request->from_date)->format('Y-m-d') . "'";
                } else if ($request->to_date != '') {
                    $whereVendorClaus .= " AND created_at < '" . Carbon::parse($request->to_date)->format('Y-m-d') . "'";
                }

                $vendorBills = VendorBill::query()
                    ->whereRaw($whereVendorClaus)
                    ->get();
                $statementReport = [];
                $allBills = [];
                $totalPaid = 0;
                foreach ($vendorBills as $vendorBill) {
                    $debitNote = DebitNoteVendorBill::query()->where('vendor_bill_id', $vendorBill->id)->get();
                    $returned = $debitNote->sum('returning_amount') + $debitNote->sum('tax_amount');
                    $paidAmount = $vendorBill->VendorPaymentItem->where('is_paid', 1)->sum('paid_amount');
                    $totalPaid += $paidAmount;
                    
                    if($paidAmount >0 and $paidAmount>$returned) {
                        $amount = $paidAmount - $returned;
                        $dueAmount = $vendorBill->bill_amount - $amount;
                    } else {
                        $dueAmount = $vendorBill->bill_amount - $paidAmount - $returned;
                    }

                    // Calculate proper due date and number of days using vendor's due_in_days
                    $billDate = Carbon::parse($vendorBill->bill_date);
                    $dueDate = $vendorBill->vendor && $vendorBill->vendor->due_in_days ? $billDate->copy()->addDays($vendorBill->vendor->due_in_days) : $billDate;
                    // For number_of_days, we want positive values for overdue and negative for not yet due
                    $numberOfDays = $dueDate->diffInDays(Carbon::today(), false); // false to get negative if due date is in future
                    
                    // Add to all bills array regardless of due amount
                    $allBills[] = [
                        'bill_number' => $vendorBill->bill_number,
                        'bill_date' => $vendorBill->bill_date,
                        'bill_type' => $vendorBill->bill_type,
                        'due_date' => $dueDate->format('Y-m-d'),
                        'bill_reference' => $vendorBill->bill_reference,
                        'total_amount' => $vendorBill->bill_amount,
                        'number_of_days' => $numberOfDays,
                        'returned_amount' => $returned,
                        'paid_amount' => $paidAmount,
                        'balance' => $vendorBill->bill_amount - $paidAmount - $returned,
                        'due_amount' => $dueAmount,
                        'created_at' => $vendorBill->created_at,
                        'tax_amount' => $vendorBill->vendorBillItems->sum('tax_amount'),
                    ];

                    // Add to statement only if due amount > 0
                    if ($dueAmount > 0) {
                        $statementReport[] = [
                            'bill_number' => $vendorBill->bill_number,
                            'bill_date' => $vendorBill->bill_date,
                            'bill_type' => $vendorBill->bill_type,
                            'due_date' => $dueDate->format('Y-m-d'),
                            'bill_reference' => $vendorBill->bill_reference,
                            'total_amount' => $vendorBill->bill_amount,
                            'number_of_days' => $numberOfDays,
                            'returned_amount' => $returned,
                            'paid_amount' => $paidAmount,
                            'balance' => $vendorBill->bill_amount - $paidAmount - $returned,
                            'due_amount' => $dueAmount,
                            'created_at' => $vendorBill->created_at,
                            'tax_amount' => $vendorBill->vendorBillItems->sum('tax_amount'),
                        ];
                    }
                }

                if ($vendor->opening_balance > 0) {
                    $statementReport[] = [
//                        'vendor' => $vendor,
                        'bill_number' => '',
                        'bill_date' => '',
                        'bill_type' => '',
                        'due_date' => '',
                        'bill_reference' => 'Opening Balance',
                        'total_amount' => $vendor->opening_balance,
                        'returned_amount' => 0,
                        'paid_amount' => 0,
                        'due_amount' => $vendor->opening_balance,
                        'created_at' => $vendor->updated_at,
                        'tax_amount' => 0,
                    ];
                }

                // Sort the account report by created_at in ascending order
                usort($statementReport, function ($a, $b) {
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
                foreach ($statementReport as $entry) {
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

                $chequePending = Cheque::query()
                    ->whereIn('status', ['pending'])
                    ->where('cheque_type', 'vendor')
                    ->where('source_id', $vendor->id)
                    ->get();

                return [
                    'cheques' => $chequePending,
                    'statement' => $statementReport,
                    'all_bills' => $allBills,
                    'aging' => [
                        '0 - 30 Days' => number_format($agingBuckets['0_30'], 2),
                        '31 - 60 Days' => number_format($agingBuckets['31_60'], 2),
                        '61 - 90 Days' => number_format($agingBuckets['61_90'], 2),
                        '91 - 120 Days' => number_format($agingBuckets['91_120'], 2),
                        'Over 120 Days' => number_format($agingBuckets['over_120'], 2),
                    ]
                ];
            },
            'Vendor Account Report fetched successfully.',
            'Failed to fetch Vendor Account Report.'
        );
    }

    public function getPurchaseReport(Request $request)
    {
        $request->validate([
            'report_by' => 'required|in:purchase-by-employee,purchase-by-vendor,purchase-by-week,purchase-by-month,purchase-by-year,purchase-by-item,purchase-by-category'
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
                    case 'purchase-by-week':
                    case 'purchase-by-month':
                    case 'purchase-by-year':
                        $vendorBills = VendorBill::query()
                            ->whereRaw($whereClause)
                            ->get();

                        $reportData = [];
                        $columns = [
                            ["headerName" => 'Vendor', "field" => 'vendor', "resizable" => true, "resizable" => true, "minWidth" => 150],
                        ];

                        foreach ($vendorBills as $vendorBill) {
                            $key = match ($reportBy) {
                                'purchase-by-week' => 'Week_' . $vendorBill->created_at->weekOfYear . '_' . $vendorBill->created_at->year,
                                'purchase-by-month' => $vendorBill->created_at->format('F') . '_' . $vendorBill->created_at->year,
                                'purchase-by-year' => 'Year_' . $vendorBill->created_at->year,
                            };

                            $headerName = match ($reportBy) {
                                'purchase-by-week' => 'Week ' . $vendorBill->created_at->weekOfYear . ' ' . $vendorBill->created_at->year,
                                'purchase-by-month' => $vendorBill->created_at->format('F') . ' ' . $vendorBill->created_at->year,
                                'purchase-by-year' => 'Year ' . $vendorBill->created_at->year,
                            };

                            $columns[] = ["headerName" => $headerName, "field" => $key, "resizable" => true, "minWidth" => 150];

                            if (!isset($reportData[$vendorBill->vendor_id])) {
                                $reportData[$vendorBill->vendor_id] = ['vendor' => $vendorBill->vendor->name . ' (' . $vendorBill->vendor->vendor_number . ')'];
                            }

                            if (!isset($reportData[$vendorBill->vendor_id][$key])) {
                                $reportData[$vendorBill->vendor_id][$key] = 0;
                            }

                            $reportData[$vendorBill->vendor_id][$key] += $vendorBill->bill_amount;
                        }

                        $report = [
                            'columns' => array_values(array_unique($columns, SORT_REGULAR)),
                            'data' => $reportData,
                        ];
                        break;
                    case 'purchase-by-employee':
                        $vendorBills = VendorBill::query()
                            ->whereRaw($whereClause)
                            ->when($request->employee_id, function ($query) use ($request) {
                                return $query->where('created_by', $request->employee_id);
                            })
                            ->get();

                        $reportData = [];
                        $columns = [
                            ["headerName" => 'Vendor', "field" => 'vendor', "resizable" => true, "resizable" => true, "minWidth" => 150],
                            ["headerName" => 'No of Deals', "field" => 'no_of_deals', "resizable" => true, "resizable" => true, "minWidth" => 150],
                            ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "resizable" => true, "minWidth" => 150],
                        ];

                        foreach ($vendorBills as $vendorBill) {

                            if (!isset($reportData[$vendorBill->vendor_id])) {
                                $reportData[$vendorBill->vendor_id] = [
                                    'vendor' => $vendorBill->vendor->name . ' (' . $vendorBill->vendor->vendor_number . ')',
                                    'no_of_deals' => 0,
                                    'total_amount' => 0,
                                ];
                            }
                            $reportData[$vendorBill->vendor_id]['no_of_deals']++;
                            $reportData[$vendorBill->vendor_id]['total_amount'] += $vendorBill->bill_amount;
                        }

                        $report = [
                            'columns' => array_values(array_unique($columns, SORT_REGULAR)),
                            'data' => array_values($reportData),
                        ];

                        break;
                    case 'purchase-by-vendor':
                        $vendorBills = VendorBill::query()
                            ->whereNotNull('vendor_id')
                            ->whereRaw($whereClause)
                            ->when($request->vendor_id, function ($q) use ($request) {
                                $q->where('vendor_id', $request->vendor_id);
                            })
                            ->get();

                        $reportData = [];
                        foreach ($vendorBills as $vendorBill) {
                            if (!isset($reportData[$vendorBill->id])) {
                                $reportData[$vendorBill->id] = [
                                    'bill' => $vendorBill->bill_number,
                                    'created_by' => $vendorBill->createdBy->name,
                                    'total_amount' => 0,
                                    'created_at' => $vendorBill->created_at->format('Y-m-d'),
                                ];
                            }
                            $reportData[$vendorBill->id]['total_amount'] += $vendorBill->bill_amount;
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Created At', "field" => 'created_at', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Bill #', "field" => 'bill', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Created By', "field" => 'created_by', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => $reportData,
                        ];

                        break;
                    case 'purchase-by-item':
                        $vendorBills = VendorBill::query()
                            ->whereRaw($whereClause)
                            ->get();

                        foreach ($$vendorBills as $vendorBill) {
                            $godReceiveNotes = $vendorBill->goodReceiveNoteVendorBill;

                            foreach ($godReceiveNotes as $godReceiveNote) {
                                $rawProducts = $godReceiveNote->goodReceiveNote->rawProducts;

                                foreach ($rawProducts as $rawProduct) {
                                    if (!isset($report[$rawProduct->id])) {
                                        $report[$rawProduct->id] = [
                                            'item' => $rawProduct->name,
                                            'total_quantity' => 0,
                                            'total_amount' => 0,
                                        ];
                                    }

                                    $report[$rawProduct->id]['total_quantity'] += $rawProduct->recevied_quantity;
                                    $report[$rawProduct->id]['total_amount'] += $rawProduct->grand_total;
                                }
                            }
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Item', "field" => 'item', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Quantity', "field" => 'total_quantity', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => array_values($report),
                        ];
                        break;
                    case 'purchase-by-category':
                        $vendorBills = VendorBill::query()
                            ->whereRaw($whereClause)
                            ->get();

                        foreach ($$vendorBills as $vendorBill) {
                            $godReceiveNotes = $vendorBill->goodReceiveNoteVendorBill;

                            foreach ($godReceiveNotes as $godReceiveNote) {
                                $rawProducts = $godReceiveNote->goodReceiveNote->rawProducts;

                                foreach ($rawProducts as $rawProduct) {
                                    if (!isset($report[$request->category_id])) {
                                        $report[$request->category_id] = [
                                            'category' => $request->category_name,
                                            'total_quantity' => 0,
                                            'total_amount' => 0,
                                        ];
                                    }

                                    $report[$request->category_id]['total_quantity'] += $rawProduct->recevied_quantity;
                                    $report[$request->category_id]['total_amount'] += $rawProduct->grand_total;
                                }
                            }
                        }

                        $report = [
                            'columns' => [
                                ["headerName" => 'Category', "field" => 'category', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Quantity', "field" => 'total_quantity', "resizable" => true, "minWidth" => 150],
                                ["headerName" => 'Total Amount', "field" => 'total_amount', "resizable" => true, "minWidth" => 150],
                            ],
                            'data' => array_values($report),
                        ];
                        break;
                    default:
                        break;
                }

                return $report;
            },
            'Purchase Report fetched successfully.',
            'Failed to fetch Purchase Report.'
        );
    }
}
