<?php

namespace App\Http\Controllers\API\Reporting;

use App\Enums\PurchaseTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\API\Finance\AccountController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountTransaction;
use App\Models\Finance\AccountType;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\Inventory\RawProduct;
use App\Models\Manufacturing\FillingCalculation;
use App\Models\Manufacturing\Production;
use App\Models\Purchase\DebitNote;
use App\Models\Purchase\GoodReceiveNote;
use App\Models\Purchase\GoodReceiveNoteItem;
use App\Models\Purchase\Vendor;
use App\Models\Purchase\VendorBill;
use App\Models\Purchase\VendorPaymentItem;
use App\Models\Sale\CreditNote;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use App\Models\Sale\DeliveryNote;
use App\Models\Sale\DeliveryNoteSaleInvoice;
use App\Models\Sale\SaleInvoice;
use App\Models\Warehouse\ProductStock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends BaseAPIController
{
    public function rawProductStock(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $rawProductParams = [];

            if (!empty($request->product_type)) {
                $rawProductParams['product_type'] = $request->product_type;
            }

            if (!empty($request->valuation_method)) {
                $rawProductParams['valuation_method'] = $request->valuation_method;
            }

            if (!empty($request->raw_product_id)) {
                $rawProductParams['id'] = $request->raw_product_id;
            }

            $rawProductsQuery = RawProduct::query()->with('unit', 'subUnit', 'thumbnail');

            if (count($rawProductParams) > 0) {
                $rawProductsQuery->where($rawProductParams);
            }

            $rawProducts = $rawProductsQuery->get();

            if (!empty($request->raw_product_id)) {
                $goodReceiveNoteItems = GoodReceiveNoteItem::query()->where('raw_product_id', $request->raw_product_id)->get();
                $fillings = FillingCalculation::query()->where('raw_product_id', $request->raw_product_id)->get();
                $deliveryNotes = DeliveryNote::query()->where('delivery_note_for', 'material')->whereHas('deliveryNoteItems', function ($query) use ($request) {
                    $query->where('raw_product_id', $request->raw_product_id);
                })->get();
                $productions = Production::query()->whereHas('productionItems', function ($query) use ($request) {
                    $query->where('raw_product_id', $request->raw_product_id);
                })->get();
            } else {
                $goodReceiveNoteItems = GoodReceiveNoteItem::all();
                $productions = Production::all();
                $fillings = FillingCalculation::all();
                $deliveryNotes = DeliveryNote::query()->where('delivery_note_for', 'material')->get();
            }

            $stock = [];
            foreach ($rawProducts as $rawProduct) {
                $valuationPrice = getValuatedUnitPrice($rawProduct->id, 'opening_price');
                $stockItem = [
                    'id' => $rawProduct->id,
                    'title' => $rawProduct->title,
                    'item_code' => $rawProduct->item_code,
                    'unit' => $rawProduct->unit->short_name,
                    'sub_unit' => $rawProduct->subUnit->short_name,
                    'product_type' => $rawProduct->product_type,
                    'valuation_method' => $rawProduct->valuation_method,
                    'stock' => [
                        'opening_stock' => $rawProduct->opening_stock,
                        'purchase_stock' => 0,
                        'sale_stock' => 0,
                        'available_stock' => $rawProduct->opening_stock,
                        'used_stock' => 0,
                    ],
                    'costing' => [
                        'opening_stock_cost' => $rawProduct->opening_stock_unit_balance,
                        'valuated_opening_stock_price' => $valuationPrice,
                        'total_valuated_opening_stock_price' => 0,
                        'selling_price' => $rawProduct->retail_price,
                        'valuated_selling_price' => $rawProduct->sale_valuated_unit_price,
                        'total_valuated_selling_price' => 0,
                    ]
                ];

                foreach ($goodReceiveNoteItems as $item) {
                    if ($item->raw_product_id == $rawProduct->id) {
                        $stockItem['stock']['purchase_stock'] += $item->received_quantity;
                    }
                }

                foreach ($productions as $production) {
                    foreach ($production->productionItems as $item) {
                        if ($item->raw_product_id == $rawProduct->id) {
                            $quantityUsed = $item->quantity * $production->no_of_quantity;
                            $stockItem['stock']['available_stock'] -= $quantityUsed;
                            $stockItem['stock']['used_stock'] += $quantityUsed;
                        }
                    }
                }

                foreach ($fillings as $filling) {
                    if ($filling->raw_product_id == $rawProduct->id) {
                        $stockItem['stock']['available_stock'] -= $filling->required_quantity;
                        $stockItem['stock']['used_stock'] += $filling->required_quantity;
                    }
                }

                foreach ($deliveryNotes as $deliveryNote) {
                    foreach ($deliveryNote->deliveryNoteItems as $item) {
                        if ($item->raw_product_id == $rawProduct->id) {
                            $stockItem['stock']['available_stock'] -= $item->delivered_quantity;
                            $stockItem['stock']['used_stock'] += $item->delivered_quantity;
                            $stockItem['stock']['sale_stock'] += $item->delivered_quantity;
                        }
                    }
                }

                // Calculate total valuated opening stock price and total valuated selling price correctly
                $stockItem['costing']['total_valuated_opening_stock_price'] = $stockItem['costing']['valuated_opening_stock_price'] * $stockItem['stock']['available_stock'];
                $stockItem['costing']['total_valuated_selling_price'] = $stockItem['costing']['valuated_selling_price'] * $stockItem['stock']['available_stock'];

                $stock[] = $stockItem;
            }

            if ($request->stock_option == 'in_stock') {
                $stock = array_filter($stock, function ($item) {
                    return $item['stock']['available_stock'] > 0;
                });
            } elseif ($request->stock_option == 'out_of_stock') {
                $stock = array_filter($stock, function ($item) {
                    return $item['stock']['available_stock'] <= 0;
                });
            }

            return array_values($stock);
        }, 'Raw Product Stock Report fetched successfully.', 'Failed to fetch Raw Product Stock Report.');
    }

    public function finishGoodsStock(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            // Check report type
            $whereClause = '1=1 ';

            if ($request->from_date) {
                $whereClause .= " AND created_at >= '" . Carbon::parse($request->from_date)->format('Y-m-d') . "' ";
            }

            if ($request->to_date) {
                $whereClause .= " AND created_at <= '" . Carbon::parse($request->to_date)->format('Y-m-d') . "' ";
            }

            if ($request->stock_option) {
                if ($request->stock_option == 'in_stock') {
                    $whereClause .= " AND quantity > 0 ";
                } else if ($request->stock_option == 'out_of_stock') {
                    $whereClause .= " AND quantity <= 0 ";
                }
            } else {
                $whereClause .= " AND quantity > 0 ";
            }

            if ($request->report_type == 'filling') {
                $whereClause .= " AND stock_type = 'finish_goods' ";
            } elseif ($request->report_type == 'production') {
                $whereClause .= " AND stock_type = 'produced_goods' ";
            } else {
                throw new \Exception('Invalid report type');
            }

            return ProductStock::query()
                ->with('productAssembly', 'productAssembly.colorCode', 'product', 'unit', 'subUnit', 'production')
                ->whereRaw($whereClause)
                ->get();

        }, 'Finish Goods Stock Report fetched successfully.', 'Failed to fetch Finish Goods Stock Report.');
    }


    public function stockReport()
    {
        return $this->doDBTransaction(
            function () {
                $rawProducts = RawProduct::with('unit', 'subUnit', 'thumbnail')->get();
                $goodReceiveNotes = GoodReceiveNote::all();
                foreach ($goodReceiveNotes as $goodReceiveNote) {
                    if ($goodReceiveNote->type == PurchaseTypeEnum::MATERIAL) {
                        $goodReceiveNote->items = $goodReceiveNote->rawProducts;
                    } else {
                        $goodReceiveNote->items = $goodReceiveNote->serviceItems;
                    }
//            $goodReceiveNote->items = $goodReceiveNote->rawProducts;
                }
                $productions = Production::with('productionItems', 'productAssembly')->get();

                foreach ($rawProducts as $rawProduct) {
                    $rawProduct->total_purchases = $rawProduct->opening_stock;
                    $rawProduct->main_uom = $rawProduct->unit->short_name;
                    $rawProduct->sub_uom = $rawProduct->subUnit->short_name;
                    $rawProduct->product = $rawProduct->title . ' (' . $rawProduct->item_code . ')';
                    foreach ($goodReceiveNotes as $goodReceiveNote) {
                        foreach ($goodReceiveNote->items as $item) {
                            if ($item->raw_product_id == $rawProduct->id)
                                $rawProduct->total_purchases += $item->received_quantity;
                        }
                    }
                    $rawProduct->available_stock = $rawProduct->total_purchases;
                    $rawProduct->used_stock = 0;
                    foreach ($productions as $production) {
                        foreach ($production->productionItems as $item) {
                            if ($item->raw_product_id == $rawProduct->id) {
                                $rawProduct->available_stock -= $item->quantity * $production->no_of_quantity;
                                $rawProduct->used_stock += $item->quantity * $production->no_of_quantity;
                            }
                        }
                    }
                }
                return $rawProducts;
            },
            'Stock Report fetched successfully.',
            'Failed to fetch Stock Report.'
        );
    }

    public function salesReport(Request $request)
    {
        if ($request->report_type === 'ledger') {
            return $this->sendResponse($this->getLedger($request->report_for, $request->customer_id, $request->sale_invoice_id), 'Ledger Report');
        } elseif ($request->report_type === 'sales') {
            $sales = SaleInvoice::query()
                ->with(['customer', 'contactPerson', 'salesman', 'deliveryNoteSaleInvoices', 'deliveryNoteSaleInvoices.deliveryNote'])
                ->where('customer_id', $request->customer_id);
//                if ($request->from_date && $request->to_date) {
//                    $sales->whereBetween('invoice_date', [$request->from_date, $request->to_date]);
//                }
            if ($request->report_for === 'customer') {
                return $this->sendResponse($sales->where('customer_id', $request->customer_id)->get(), 'Sales Report');
            } elseif ($request->report_for === 'salesman') {
                return $this->sendResponse($sales->where('salesman_id', $request->salesman_id)->get(), 'Sales Report');
            } else {
                return $this->sendError('Invalid Report For');
            }
        } else {
            return $this->sendError('Invalid Report Type');
        }
    }

    public function getLedger($for, $id, $ledgerIds = null)
    {
        if ($for === 'customer') {
            $customerPayments = CustomerPayment::query()
                ->with(['customer', 'paymentMethod', 'customerPaymentDetails.saleInvoice', 'bankAccount'])
                ->where('customer_id', $id)
                ->latest();
            if ($ledgerIds) {
                $customerPayments->whereIn('id', $ledgerIds);
            }
            return $customerPayments->get();
        }
    }

    public function purchaseReport(Request $request)
    {
        $data = [
            'title' => 'Purchase Report',
            'date' => date('Y-m-d'),
            'purchases' => [
                ['date' => '2021-01-01', 'amount' => 1000],
                ['date' => '2021-01-02', 'amount' => 2000],
                ['date' => '2021-01-03', 'amount' => 3000],
                ['date' => '2021-01-04', 'amount' => 4000],
                ['date' => '2021-01-05', 'amount' => 5000],
            ]
        ];

        return response()->json($data);
    }

    public function expenseReport(Request $request)
    {
        $data = [
            'title' => 'Expense Report',
            'date' => date('Y-m-d'),
            'expenses' => [
                ['date' => '2021-01-01', 'amount' => 1000],
                ['date' => '2021-01-02', 'amount' => 2000],
                ['date' => '2021-01-03', 'amount' => 3000],
                ['date' => '2021-01-04', 'amount' => 4000],
                ['date' => '2021-01-05', 'amount' => 5000],
            ]
        ];

        return response()->json($data);
    }

    public function incomeReport(Request $request)
    {
        $data = [
            'title' => 'Income Report',
            'date' => date('Y-m-d'),
            'incomes' => [
                ['date' => '2021-01-01', 'amount' => 1000],
                ['date' => '2021-01-02', 'amount' => 2000],
                ['date' => '2021-01-03', 'amount' => 3000],
                ['date' => '2021-01-04', 'amount' => 4000],
                ['date' => '2021-01-05', 'amount' => 5000],
            ]
        ];

        return response()->json($data);
    }

    public function vendorAccountReport(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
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
                $accountReport = [];
                foreach ($vendorBills as $vendorBill) {
                    $accountReport[] = [
                        'vendor' => $vendorBill->vendor,
                        'bill_number' => $vendorBill->bill_number,
                        'bill_date' => $vendorBill->bill_date,
                        'bill_reference' => $vendorBill->bill_reference,
                        'total_amount' => $vendorBill->bill_amount,
                        'paid_amount' => $vendorBill->vendorPayments->sum('total_paid'),
                        'due_amount' => $vendorBill->bill_amount - $vendorBill->vendorPayments->sum('total_paid'),
                    ];
                }

                return $accountReport;
            },
            'Vendor Account Report fetched successfully.',
            'Failed to fetch Vendor Account Report.'
        );
    }

    public function vendorStatementReport(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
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
                $accountReport = [];
                foreach ($vendorBills as $vendorBill) {
                    $accountReport[] = [
                        'vendor' => $vendorBill->vendor,
                        'bill_number' => $vendorBill->bill_number,
                        'bill_date' => $vendorBill->bill_date,
                        'bill_reference' => $vendorBill->bill_reference,
                        'total_amount' => $vendorBill->bill_amount,
                        'paid_amount' => $vendorBill->vendorPayments->sum('total_paid'),
                        'due_amount' => $vendorBill->bill_amount - $vendorBill->vendorPayments->sum('total_paid'),
                    ];
                }

                return $accountReport;
            },
            'Vendor Account Report fetched successfully.',
            'Failed to fetch Vendor Account Report.'
        );
    }

//    public function customerAccountReport(Request $request)
//    {
//        return $this->doDBTransaction(
//            function () use ($request) {
//                if ($request->filled('customer_id') && $request->customer_id != 'all') {
//                    $customerId = $request->customer_id;
//                } else {
//                    $customerId = null;
//                }
//
//                $accountTransactions = AccountTransaction::query()
//                    ->when($customerId, function ($q) use ($customerId, $request) {
//                        // Join with each related table based on transaction_through
//                        $q->where(function ($query) use ($customerId) {
//                            $query->where(function ($q) use ($customerId) {
//                                $q->where('transaction_through', 'sale_invoice')
//                                    ->whereHas('saleInvoice', function ($query) use ($customerId) {
//                                        $query->where('customer_id', $customerId);
//                                    });
//                            })
//                                ->orWhere(function ($q) use ($customerId) {
//                                    $q->where('transaction_through', 'customer_payment')
//                                        ->whereHas('customerPayment', function ($query) use ($customerId) {
//                                            $query->where('customer_id', $customerId);
//                                        });
//                                })
//                                ->orWhere(function ($q) use ($customerId) {
//                                    $q->where('transaction_through', 'general_payment_voucher')
//                                        ->whereHas('generalPaymentVoucher', function ($query) use ($customerId) {
//                                            $query->whereHasMorph(
//                                                'subject',
//                                                Customer::class,
//                                                function ($query) use ($customerId) {
//                                                    $query->where('subject_id', $customerId);
//                                                });
//                                        });
//                                })
//                                ->orWhere(function ($q) use ($customerId) {
//                                    $q->where('transaction_through', 'general_receipt_voucher')
//                                        ->whereHas('generalReceiptVoucher', function ($query) use ($customerId) {
//                                            $query->whereHasMorph(
//                                                'subject',
//                                                Customer::class,
//                                                function ($query) use ($customerId) {
//                                                    $query->where('subject_id', $customerId);
//                                                });
//                                        });
//                                })
//                                ->orWhere(function ($q) use ($customerId) {
//                                    $q->where('transaction_through', 'customer')
//                                        ->where('source_id', $customerId);
//                                });
//                        });
//                    })
//                    ->when($request->from_date, function ($q) use ($request) {
//                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->format('Y-m-d'));
//                    })
//                    ->when($request->to_date, function ($q) use ($request) {
//                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->format('Y-m-d'));
//                    })
//                    ->orderBy('created_at', 'desc')
//                    ->get();
//
//                $accountReport = [];
//                $accountController = new AccountController();
//                // transaction to customer or by customer
//                // sale invoice, customer payment, general payment voucher, general receipt voucher
//
//                foreach ($accountTransactions as $accountTransaction) {
//                    $accountReport[] = [
//                        'created_at' => $accountTransaction->created_at,
//                        'transaction_code' => $accountTransaction->transaction_code,
//                        'document_no' => $accountController->getDocumentNumber($accountTransaction->transaction_through, $accountTransaction->source_id),
//                        'transaction_through' => $accountTransaction->transaction_through,
//                        'description' => $accountTransaction->description,
//                        'account_name' => $accountTransaction->account->code . ' - ' . $accountTransaction->account->name,
//                        'transaction_type' => $accountTransaction->type,
//                        'amount' => $accountTransaction->amount,
//                    ];
//                }
//
//                return $accountReport;
//            },
//            'Customer Account Report fetched successfully.',
//            'Failed to fetch Customer Account Report.'
//        );
//    }

    public function customerAccountReport(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                // Filter customer ID if provided, else set it to null for all customers
                $customerId = $request->filled('customer_id') && $request->customer_id != 'all' ? $request->customer_id : null;

                // Step 1: Calculate Opening Balance (balance up to the 'from_date')
                $openingBalance = AccountTransaction::query()
                    ->when($customerId, function ($q) use ($customerId) {
                        $q->where(function ($query) use ($customerId) {
                            $query->where('transaction_through', 'sale_invoice')
                                ->orWhere('transaction_through', 'customer_payment');
                        })
                            ->where('customer_id', $customerId);
                    })
                    ->when($request->from_date, function ($q) use ($request) {
                        $q->where('created_at', '<', Carbon::parse($request->from_date)->startOfDay());
                    })
                    ->sum('amount');

                // Step 2: Retrieve Transactions within Date Range
                $accountTransactions = AccountTransaction::query()
                    ->when($customerId, function ($q) use ($customerId) {
                        $q->where(function ($query) use ($customerId) {
                            $query->where('transaction_through', 'sale_invoice')
                                ->orWhere('transaction_through', 'customer_payment');
                        })
                            ->where('customer_id', $customerId);
                    })
                    ->when($request->from_date, function ($q) use ($request) {
                        $q->where('created_at', '>=', Carbon::parse($request->from_date)->format('Y-m-d'));
                    })
                    ->when($request->to_date, function ($q) use ($request) {
                        $q->where('created_at', '<=', Carbon::parse($request->to_date)->format('Y-m-d'));
                    })
                    ->orderBy('created_at', 'asc')
                    ->get();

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

    public function customerStatementReport(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $whereClause = '1=1 ';
                $customer = null;
                if (isset($request->customer_id) and $request->customer_id != 'all') {
                    $customer = Customer::query()->find($request->customer_id);
                    $whereClause .= ' AND customer_id=' . $request->customer_id;
                }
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
                    // Calculate discount amount for this invoice
                    $discountAmount = $invoice->customerPayments->sum(function($payment) {
                        return $payment->customerPayment ? $payment->customerPayment->discount_amount : 0;
                    });

                    $accountReport[] = [
                        'customer' => $invoice->customer,
                        'sale_invoice_code' => $invoice->sale_invoice_code,
                        'invoice_date' => $invoice->invoice_date,
                        'payment_reference' => $invoice->payment_reference,
                        'total_amount' => $invoice->total_amount,
                        'received_amount' => $invoice->customerPayments->sum('received_amount'),
                        'discount_amount' => $discountAmount,
                        'due_amount' => $invoice->total_amount - $invoice->customerPayments->sum('received_amount') - $discountAmount,
                    ];
                }

                if($customer && $customer->opening_balance)
                return $accountReport;
            },
            'Customer Account Report fetched successfully.',
            'Failed to fetch Customer Account Report.'
        );
    }

    public function getTrialBalanceSheet()
    {
        return $this->doDBTransaction(
            function () {
                $accounts = Account::query()->get();
                $trialBalanceSheet = collect();

                foreach ($accounts as $account) {
                    // Initialize array for this account type
                    $accountData = [
                        'account' => $account,
                        'debit' => 0,
                        'credit' => 0,
                    ];
                    $debit = 0;
                    $credit = 0;

                    // Filter transactions for the current account type
                    if (sizeof($account->transactions) > 0) {
                        foreach ($account->transactions as $transaction) {
                            if ($transaction->type == 'debit') {
                                $debit += $transaction->amount;
                            } else {
                                $credit += $transaction->amount;
                            }
                        }

                        $increaseWithDebit = $account->accountType->increase == 'debit';

                        if ($increaseWithDebit) {
                            if ($debit - $credit > 0) {
                                $accountData['debit'] = $debit - $credit;
                            } else {
                                $accountData['credit'] = $credit - $debit;
                            }
                        } else {
                            if ($credit - $debit > 0) {
                                $accountData['credit'] = $credit - $debit;
                            } else {
                                $accountData['debit'] = $credit - $debit;
                            }
                        }
                        if ($accountData['debit'] != 0 || $accountData['credit'] != 0) {
                            $trialBalanceSheet->push($accountData);
                        }
                    }
                }

                return $trialBalanceSheet;
            },
            'Trial Balance Sheet fetched successfully.',
            'Failed to fetch Trial Balance Sheet.'
        );
    }

    public function outstandingReport(Request $request)
    {
        $request->validate([
            'filter_by' => 'required|in:customer,salesman,vendor,employee',
            'filter_for' => 'nullable|integer',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $accountReport = [];

                if ($request->filter_by === 'customer') {
                    // Fetch customer invoices with optional filters
                    $saleInvoices = SaleInvoice::with(['customer', 'customerPayments']) // Eager load the relationships
                    ->when($request->from_date && $request->to_date, function ($query) use ($request) {
                        $query->whereBetween('created_at', [Carbon::parse($request->from_date), Carbon::parse($request->to_date)]);
                    })
                        ->when($request->from_date && !$request->to_date, function ($query) use ($request) {
                            $query->where('created_at', '>=', Carbon::parse($request->from_date));
                        })
                        ->when($request->to_date && !$request->from_date, function ($query) use ($request) {
                            $query->where('created_at', '<=', Carbon::parse($request->to_date));
                        })
                        ->when($request->filter_for, function ($query) use ($request) {
                            $query->where('customer_id', $request->filter_for);
                        })
                        ->get()
                        ->groupBy('customer_id'); // Group by customer_id to organize by each customer

                    // Calculate remaining balances for each customer
                    foreach ($saleInvoices as $customerId => $invoices) {
                        $totalInvoiceAmount = $invoices->sum('total_amount');

                        // Calculate total received amount and discount amount by iterating over each invoice
                        $totalReceivedAmount = 0;
                        $totalDiscountAmount = 0;
                        foreach ($invoices as $invoice) {
                            $totalReceivedAmount += $invoice->customerPayments->sum('received_amount');
                            $totalDiscountAmount += $invoice->customerPayments->sum(function($payment) {
                                return $payment->customerPayment ? $payment->customerPayment->discount_amount : 0;
                            });
                        }

                        $totalEffectivePayment = $totalReceivedAmount + $totalDiscountAmount;
                        if ($totalEffectivePayment < $totalInvoiceAmount) {
                            $customer = $invoices->first()->customer;
                            $remainingBalance = $totalInvoiceAmount - $totalEffectivePayment;

                            $accountReport[] = [
                                'name' => $customer->name . ' (' . $customer->customer_code . ')',
                                'email' => $customer->email,
                                'phone' => $customer->phone,
                                'type_designation' => $customer->customerType->name ?? '', // Adjust as needed
                                'payable_receivable' => $remainingBalance,
                            ];
                        }
                    }
                } elseif ($request->filter_by === 'vendor') {
                    // Fetch vendor bills with optional filters
                    $vendorBills = VendorBill::with(['vendor', 'vendorPayments'])
                        ->when($request->from_date && $request->to_date, function ($query) use ($request) {
                            $query->whereBetween('created_at', [Carbon::parse($request->from_date), Carbon::parse($request->to_date)]);
                        })
                        ->when($request->from_date && !$request->to_date, function ($query) use ($request) {
                            $query->where('created_at', '>=', Carbon::parse($request->from_date));
                        })
                        ->when($request->to_date && !$request->from_date, function ($query) use ($request) {
                            $query->where('created_at', '<=', Carbon::parse($request->to_date));
                        })
                        ->when($request->filter_for, function ($query) use ($request) {
                            $query->where('vendor_id', $request->filter_for);
                        })
                        ->get()
                        ->groupBy('vendor_id'); // Group by vendor_id to organize by each vendor

                    // Calculate remaining balances for each vendor
                    foreach ($vendorBills as $vendorId => $bills) {
                        $totalBillAmount = $bills->sum('bill_amount');

                        // Calculate total paid amount by iterating over each bill
                        $totalPaidAmount = 0;
                        foreach ($bills as $bill) {
                            $totalPaidAmount += $bill->vendorPayments->sum('paid_amount');
                        }

                        if ($totalPaidAmount < $totalBillAmount) {
                            $vendor = $bills->first()->vendor;
                            $remainingBalance = $totalBillAmount - $totalPaidAmount;

                            $accountReport[] = [
                                'name' => $vendor->name . ' (' . $vendor->vendor_number . ')',
                                'email' => $vendor->email,
                                'phone' => $vendor->phone,
                                'type_designation' => $vendor->vendorType->name ?? '', // Adjust as needed
                                'payable_receivable' => $remainingBalance,
                            ];
                        }
                    }
                }
                return $accountReport;
            },
            'Outstanding Report fetched successfully.',
            'Failed to fetch Outstanding Report.'
        );
    }
}
