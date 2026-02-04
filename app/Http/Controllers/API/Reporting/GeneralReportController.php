<?php

namespace App\Http\Controllers\API\Reporting;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\SaleInvoice;
use Carbon\Carbon;
use Illuminate\Http\Request;

class GeneralReportController extends BaseAPIController
{
    public function outstandingReport(Request $request)
    {
        $request->validate([
            'filter_by' => 'required|in:customer,salesman,vendor,employee',
            'salesman_id' => 'nullable|exists:users,id',
            'filter_for' => 'nullable|integer',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $accountReport = [];

//                if ($request->filter_by === 'customer') {
//                    // Fetch customer invoices with optional filters
//                    $customer = Customer::query()->find($request->filter_for);
//                    $saleInvoices = SaleInvoice::with(['customer', 'customerPayments']) // Eager load the relationships
//                    ->when($request->from_date && $request->to_date, function ($query) use ($request) {
//                        $query->whereBetween('created_at', [Carbon::parse($request->from_date), Carbon::parse($request->to_date)]);
//                    })
//                        ->when($request->from_date && !$request->to_date, function ($query) use ($request) {
//                            $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                        })
//                        ->when($request->to_date && !$request->from_date, function ($query) use ($request) {
//                            $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                        })
//                        ->when($request->filter_for, function ($query) use ($request) {
//                            $query->where('customer_id', $request->filter_for);
//                        })
//                        ->get()
//                        ->groupBy('customer_id'); // Group by customer_id to organize by each customer
//
//
//                    // Calculate remaining balances for each customer
//                    foreach ($saleInvoices as $customerId => $invoices) {
////                        dd($invoices);
//                        $totalInvoiceAmount = $invoices->sum('total_amount');
//
//                        // Calculate total received amount by iterating over each invoice
//                        $totalReceivedAmount = 0;
//                        $totalCreditNoteAmount = 0;
//                        $openingBalancePayment = 0;
//
//                        //$totalReceivedAmount = CustomerPayment::query()
//                        //  	->when($request->filter_for, function ($query) use ($request) {
//                        //      $query->where('customer_id', $request->filter_for);
//                        //    })
//                        //  	->withWhereHas('customerPaymentDetails', function ($query) {
//                        //        $query->where('is_paid', 1);
//                        //    })
//                        //  	->sum('total_received');
//
//                        $customerPayments = CustomerPayment::query()
//                            ->when($request->filter_for, function ($query) use ($request) {
//                                $query->where('customer_id', $request->filter_for);
//                            })
//                            ->get();
//
//                        $totalOpeningBalancePaid = 0;
//                        $totalReceivedAmount = 0;
//                        foreach ($customerPayments as $customerPayment) {
//                            $totalOpeningBalancePaid += $customerPayment->customerPaymentDetails->where('is_paid', 1)->where('payment_for', 'opening_balance')->sum('received_amount');
//                            $totalReceivedAmount += $customerPayment->customerPaymentDetails->where('is_paid', 1)->where('payment_for', '<>', 'opening_balance')->sum('received_amount');
//                        }
//
////                        dd($totalReceivedAmount);
//
//                        //dd($totalReceivedAmount, $totalOpeningBalancePaid);
//
//                        foreach ($invoices as $invoice) {
//                            $totalCreditNoteAmount += $invoice->creditNoteSaleInvoice->sum('returning_amount') + $invoice->creditNoteSaleInvoice->sum('tax_amount');
//                        }
//
//                        $customer = $invoices->first()->customer;
//                        //dd($customer->opening_balance);
//                        $remainingBalance = ($totalInvoiceAmount - $totalReceivedAmount) - $totalCreditNoteAmount;
//                        //$amount = $remainingBalance + $customer->opening_balance + $totalOpeningBalancePaid;
//                        $amount = $remainingBalance + $customer->opening_balance;
////                          if(isset($accountReport[$customer->customer_code])) {
////
////                          } else {
////
////                          }
//                        $accountReport[] = [
//                            'name' => $customer->name . ' (' . $customer->customer_code . ')',
//                            'email' => $customer->email,
//                            'phone' => $customer->phone,
//                            'type_designation' => $customer->customerType->name ?? '', // Adjust as needed
//                            'payable_receivable' => max($amount, 0),
//                        ];
//
//                    }
//                    //dd($accountReport);
//                }
//                if ($request->filter_by === 'customer') {
//                    // Get all customers if no specific filter
//                    $customers = $request->filter_for
//                        ? Customer::query()->where('id', $request->filter_for)->get()
//                        : Customer::all();
//
////                    dd($request->salesman_id);
//
//                    foreach ($customers as $customer) {
//                        $saleInvoices = SaleInvoice::query()
//                            ->with(['customer', 'customerPayments', 'creditNoteSaleInvoice'])
//                            ->where('customer_id', $customer->id)
//                            ->when($request->from_date && $request->to_date, function ($query) use ($request) {
//                                $query->whereBetween('created_at', [
//                                    Carbon::parse($request->from_date),
//                                    Carbon::parse($request->to_date)
//                                ]);
//                            })
//                            ->when($request->from_date && !$request->to_date, function ($query) use ($request) {
//                                $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                            })
//                            ->when($request->salesman_id, function ($query) use ($request) {
//                                $query->where('salesman_id', $request->salesman_id);
//                            })
//                            ->when($request->to_date && !$request->from_date, function ($query) use ($request) {
//                                $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                            })
//                            ->get();
//
//                        $totalInvoiceAmount = $saleInvoices->sum('total_amount');
//                        $totalCreditNoteAmount = $saleInvoices->sum(function ($invoice) use ($request) {
//                            $totalReturningAmount = $invoice
//                                ->creditNoteSaleInvoice
//                                ->whereHas('saleInvoice', function ($query) use ($request) {
//                                    $query->when($request->salesman_id, function ($query) use ($request) {
//                                        $query->where('salesman_id', $request->salesman_id);
//                                    });
//                                })
//                                ->sum('returning_amount');
//                            $totalTaxAmount = $invoice
//                                ->creditNoteSaleInvoice
//                                ->whereHas('saleInvoice', function ($query) use ($request) {
//                                    $query->when($request->salesman_id, function ($query) use ($request) {
//                                        $query->where('salesman_id', $request->salesman_id);
//                                    });
//                                })
//                                ->sum('tax_amount');
//                            return $totalReturningAmount + $totalTaxAmount;
//
//                        });
//
//                        $customerPayments = CustomerPayment::query()
//                            ->where('customer_id', $customer->id)
//                            ->with('customerPaymentDetails')
//                            ->whereHas('customerPaymentDetails', function ($query) use ($request) {
//                                $query->whereHas('saleInvoice', function ($query) use ($request) {
//                                    $query->when($request->salesman_id, function ($query) use ($request) {
//                                        $query->where('salesman_id', $request->salesman_id);
//                                    });
//                                });
//                            })
//                            ->get();
//
//                        $totalOpeningBalancePaid = $customerPayments->sum(function ($payment) {
//                            return $payment->customerPaymentDetails
//                                ->where('is_paid', 1)
//                                ->where('payment_for', 'opening_balance')
//                                ->sum('received_amount');
//                        });
//
//                        $totalReceivedAmount = $customerPayments->sum(function ($payment) use ($request) {
//                            return $payment->customerPaymentDetails()
//                                ->where('is_paid', 1)
//                                ->where('payment_for', '<>', 'opening_balance')
//                                ->whereHas('saleInvoice', function ($query) use ($request) {
//                                    $query->when($request->salesman_id, function ($query) use ($request) {
//                                        $query->where('salesman_id', $request->salesman_id);
//                                    });
//                                })
//                                ->sum('received_amount');
//                        });
//
////                        $totalReceivedAmount = $customerPayments->sum(function($payment) use ($request) {
////                            return $payment->customerPaymentDetails
////                                ->with(['saleInvoice'=>function($query) use ($request) {
////                                    $query->when($request->salesman_id, function ($query) use ($request) {
////                                        $query->where('salesman_id', $request->salesman_id);
////                                    });
////                                }])
////                                ->where('is_paid', 1)
////                                ->where('payment_for', '<>', 'opening_balance')
////                                ->sum('received_amount');
////                        });
//
//                        $remainingBalance = ($totalInvoiceAmount - $totalReceivedAmount) - $totalCreditNoteAmount;
//                        $amount = $remainingBalance + $customer->opening_balance;
//
//                        $accountReport[$customer->customer_code] = [
//                            'name' => $customer->name . ' (' . $customer->customer_code . ')',
//                            'email' => $customer->email,
//                            'phone' => $customer->phone,
//                            'type_designation' => $customer->customerType->name ?? '',
//                            'payable_receivable' => max($amount, 0),
//                        ];
//                    }
//
//                    // Return as array if filtered, as object if not
//                    return $request->filter_for
//                        ? array_values($accountReport)
//                        : (object)$accountReport;
//
//                }

                if ($request->filter_by === 'customer') {
                    $customers = $request->filter_for
                        ? Customer::query()->where('id', $request->filter_for)->get()
                        : Customer::all();

                    foreach ($customers as $customer) {
                        $saleInvoices = SaleInvoice::query()
                            ->with([
                                'customer',
                                'customerPayments',
                                'creditNoteSaleInvoice.saleInvoice' // Important: load related saleInvoice inside creditNote
                            ])
                            ->where('customer_id', $customer->id)
                            ->when($request->from_date && $request->to_date, function ($query) use ($request) {
                                $query->whereBetween('created_at', [
                                    Carbon::parse($request->from_date),
                                    Carbon::parse($request->to_date)
                                ]);
                            })
                            ->when($request->from_date && !$request->to_date, function ($query) use ($request) {
                                $query->where('created_at', '>=', Carbon::parse($request->from_date));
                            })
                            ->when($request->to_date && !$request->from_date, function ($query) use ($request) {
                                $query->where('created_at', '<=', Carbon::parse($request->to_date));
                            })
                            ->when($request->salesman_id, function ($query) use ($request) {
                                $query->where('salesman_id', $request->salesman_id);
                            })
                            ->get();

                        $totalInvoiceAmount = $saleInvoices->sum('total_amount');

                        $totalCreditNoteAmount = $saleInvoices->sum(function ($invoice) use ($request) {
                            $filteredCreditNotes = $invoice->creditNoteSaleInvoice->filter(function ($creditNote) use ($request) {
                                if ($request->salesman_id) {
                                    return $creditNote->saleInvoice && $creditNote->saleInvoice->salesman_id == $request->salesman_id;
                                }
                                return true;
                            });

                            $totalReturningAmount = $filteredCreditNotes->sum('returning_amount');
                            $totalTaxAmount = $filteredCreditNotes->sum('tax_amount');

                            return $totalReturningAmount + $totalTaxAmount;
                        });

                        $customerPayments = CustomerPayment::query()
                            ->where('customer_id', $customer->id)
                            ->with(['customerPaymentDetails.saleInvoice'])
                            ->when($request->salesman_id, function ($query) use ($request) {
                                $query->whereHas('customerPaymentDetails.saleInvoice', function ($query) use ($request) {
                                    $query->where('salesman_id', $request->salesman_id);
                                });
                            })
                            ->get();

                        $totalOpeningBalancePaid = $customerPayments->sum(function ($payment) {
                            return $payment->customerPaymentDetails
                                ->where('is_paid', 1)
                                ->where('payment_for', 'opening_balance')
                                ->sum('received_amount');
                        });

                        $totalReceivedAmount = $customerPayments->sum(function ($payment) use ($request) {
                            return $payment->customerPaymentDetails
                                ->filter(function ($detail) use ($request) {
                                    if ($request->salesman_id) {
                                        return $detail->saleInvoice && $detail->saleInvoice->salesman_id == $request->salesman_id;
                                    }
                                    return true;
                                })
                                ->where('is_paid', 1)
                                ->where('payment_for', '<>', 'opening_balance')
                                ->sum('received_amount');
                        });

                        $remainingBalance = ($totalInvoiceAmount - $totalReceivedAmount) - $totalCreditNoteAmount;
                        $amount = $remainingBalance + $customer->opening_balance;

                        $accountReport[$customer->customer_code] = [
                            'name' => $customer->name . ' (' . $customer->customer_code . ')',
                            'email' => $customer->email,
                            'phone' => $customer->phone,
                            'salesman_ids' => $saleInvoices->pluck('salesman_id'),
                            'invoice_ids' => $saleInvoices->pluck('id'),
                            'type_designation' => $customer->customerType->name ?? '',
                            'payable_receivable' => max($amount, 0),
                        ];
                    }

                    return $request->filter_for
                        ? array_values($accountReport)
                        : (object)$accountReport;
                }

                elseif ($request->filter_by === 'vendor') {
                    // Get all vendors if no specific filter
                    $vendors = $request->filter_for
                        ? Vendor::query()->where('id', $request->filter_for)->get()
                        : Vendor::all();

                    foreach ($vendors as $vendor) {
                        $vendorBills = VendorBill::query()
                            ->with(['vendor', 'vendorPayments', 'debitNoteVendorBill'])
                            ->where('vendor_id', $vendor->id)
                            ->when($request->from_date && $request->to_date, function ($query) use ($request) {
                                $query->whereBetween('created_at', [
                                    Carbon::parse($request->from_date),
                                    Carbon::parse($request->to_date)
                                ]);
                            })
                            ->when($request->from_date && !$request->to_date, function ($query) use ($request) {
                                $query->where('created_at', '>=', Carbon::parse($request->from_date));
                            })
                            ->when($request->to_date && !$request->from_date, function ($query) use ($request) {
                                $query->where('created_at', '<=', Carbon::parse($request->to_date));
                            })
                            ->get();

                        $totalBillAmount = $vendorBills->sum('bill_amount');

                        $totalPaidAmount = $vendorBills->sum(function ($bill) {
                            return $bill->vendorPayments->where('is_paid', 1)->sum('paid_amount');
                        });

                        $totalDebitAmount = $vendorBills->sum(function ($bill) {
                            return $bill->debitNoteVendorBill->sum('returning_amount') +
                                $bill->debitNoteVendorBill->sum('tax_amount');
                        });

                        $remainingBalance = $totalBillAmount - $totalPaidAmount - $totalDebitAmount;
                        $amount = $remainingBalance + $vendor->opening_balance;

                        $accountReport[$vendor->vendor_number] = [
                            'name' => $vendor->name . ' (' . $vendor->vendor_number . ')',
                            'email' => $vendor->email,
                            'phone' => $vendor->phone,
                            'type_designation' => $vendor->vendorType->name ?? '',
                            'payable_receivable' => max($amount, 0),
                        ];
                    }

                    // Return as array if filtered, as object if not
                    return $request->filter_for
                        ? array_values($accountReport)
                        : (object)$accountReport;
                }
                return $accountReport;
            },
            'Outstanding Report fetched successfully.',
            'Failed to fetch Outstanding Report.'
        );
    }
}
