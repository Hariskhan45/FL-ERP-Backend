<?php

namespace App\Http\Controllers\API\Reporting;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Finance\Account;
use App\Models\Finance\AccountTransaction;
use App\Models\Finance\BankAccount;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\Finance\InternalTransfer;
use App\Models\Purchase\VendorPayment;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;

class FinanceReportController extends BaseAPIController
{
    public function getTrialBalanceSheet(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $fromDate = $request->from_date;
                $toDate = $request->to_date;

                $accounts = Account::query()->get();
                $trialBalanceSheet = collect();

                foreach ($accounts as $account) {
                    // Initialize array for this account
                    $accountData = [
                        'account' => $account,
                        'debit' => 0,
                        'credit' => 0,
                    ];
                    $debit = 0;
                    $credit = 0;

                    // Query transactions with optional date filtering
                    $query = $account->transactions();

                    if ($fromDate) {
                        $query->whereDate('created_at', '>=', $fromDate);
                    }

                    if ($toDate) {
                        $query->whereDate('created_at', '<=', $toDate);
                    }

                    $transactions = $query->get();

                    if ($transactions->isNotEmpty()) {
                        foreach ($transactions as $transaction) {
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

//    public function getTrialBalanceSheet(Request $request)
//    {
//        return $this->doDBTransaction(
//            function () use ($request) {
//                $fromDate = $request->from_date;
//                $toDate = $request->to_date;
//
//                $accounts = Account::query()->get();
//                $trialBalanceSheet = collect();
//
//                foreach ($accounts as $account) {
//                    // Initialize array for this account type
//                    $accountData = [
//                        'account' => $account,
//                        'debit' => 0,
//                        'credit' => 0,
//                    ];
//                    $debit = 0;
//                    $credit = 0;
//
//                    // Filter transactions for the current account type
//                    if (sizeof($account->transactions) > 0) {
//                        foreach ($account->transactions as $transaction) {
//                            if ($transaction->type == 'debit') {
//                                $debit += $transaction->amount;
//                            } else {
//                                $credit += $transaction->amount;
//                            }
//                        }
//
//                        $increaseWithDebit = $account->accountType->increase == 'debit';
//
//                        if ($increaseWithDebit) {
//                            if ($debit - $credit > 0) {
//                                $accountData['debit'] = $debit - $credit;
//                            } else {
//                                $accountData['credit'] = $credit - $debit;
//                            }
//                        } else {
//                            if ($credit - $debit > 0) {
//                                $accountData['credit'] = $credit - $debit;
//                            } else {
//                                $accountData['debit'] = $credit - $debit;
//                            }
//                        }
//                        if ($accountData['debit'] != 0 || $accountData['credit'] != 0) {
//                            $trialBalanceSheet->push($accountData);
//                        }
//                    }
//                }
//
//                return $trialBalanceSheet;
//            },
//            'Trial Balance Sheet fetched successfully.',
//            'Failed to fetch Trial Balance Sheet.'
//        );
//    }

//    public function bankStatement(Request $request)
//    {
//        return $this->doDBTransaction(
//            function () use ($request) {
//                if ($request->bank_account_id !== 'all' and $request->bank_account_id !== 0) {
//                    $bankAccounts = BankAccount::query()
//                        ->whereNotNull('account_id')
//                        ->where('id', $request->bank_account_id)
//                        ->get();
//                } else {
//                    $bankAccounts = BankAccount::query()
//                        ->whereNotNull('account_id')
//                        ->get();
//                }
//
//                // incoming payment
//                $customerPayments = CustomerPayment::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereIn('receiving_account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                // incoming amount
//                $generalReceiptVouchers = GeneralReceiptVoucher::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereIn('receiving_account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                //incoming amount
//                $transfersTo = InternalTransfer::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereIn('to_account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                //incoming amount
//                $openingBalances = AccountTransaction::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereRaw("description like '%Opening balance%'")
//                    ->whereIn('account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                // outgoing amount
//                $generalPaymentVouchers = GeneralPaymentVoucher::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereIn('paying_account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                // outgoing amount
//                $vendorPayments = VendorPayment::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereIn('paying_account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                //outgoing amount
//                $transfersFrom = InternalTransfer::query()
//                    ->when($request->from_date, function ($query) use ($request) {
//                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
//                    })
//                    ->when($request->to_date, function ($query) use ($request) {
//                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
//                    })
//                    ->whereIn('from_account_id', $bankAccounts->pluck('account_id'))
//                    ->get();
//
//                $bankStatement = [];
//
//                foreach ($customerPayments as $customerPayment) {
//                    $bankStatement[] = [
//                        'created_at' => $customerPayment->created_at,
//                        'account' => $customerPayment->receivingAccount,
//                        'document_number' => $customerPayment->payment_code,
//                        'transaction_type' => 'incoming',
//                        'source_type' => 'Customer',
//                        'description' => "Customer payment cleared",
//                        'source' => $customerPayment->customer->name,
//                        'debit' => 0,
//                        'credit' => $customerPayment->total_received,
//                        'running_balance' => 0
//                    ];
//                }
//
//                foreach ($generalReceiptVouchers as $generalReceiptVoucher) {
//                    $bankStatement[] = [
//                        'created_at' => $generalReceiptVoucher->created_at,
//                        'account' => $generalReceiptVoucher->receivingAccount,
//                        'document_number' => $generalReceiptVoucher->payment_code,
//                        'transaction_type' => 'incoming',
//                        'source_type' => $generalReceiptVoucher->subject_category,
//                        'source' => $generalReceiptVoucher->subject_category == 'Walk In'
//                            ? $generalReceiptVoucher->name
//                            : $generalReceiptVoucher->subject->name || '',
//                        'description' => "general receipt cleared",
//                        'debit' => 0,
//                        'credit' => $generalReceiptVoucher->paymentItems->sum('grand_total'),
//                        'running_balance' => 0,
//                    ];
//                }
//
//                foreach ($transfersTo as $transfer) {
//                    $bankStatement[] = [
//                        'created_at' => $transfer->created_at,
//                        'account' => $transfer->toAccount,
//                        'document_number' => $transfer->internal_transfer_code,
//                        'transaction_type' => 'incoming',
//                        'source_type' => 'Contra Transaction',
//                        'source' => $transfer->reference_no,
//                        'description' => "Amount received viva Contra Transferred",
//                        'debit' => 0,
//                        'credit' => $transfer->amount,
//                        'running_balance' => 0
//                    ];
//                }
//
//                foreach ($openingBalances as $openingBalance) {
//                    $bankStatement[] = [
//                        'created_at' => $openingBalance->created_at,
//                        'account' => $openingBalance->account,
//                        'document_number' => $openingBalance->transaction_code,
//                        'transaction_type' => 'incoming',
//                        'source_type' => 'Opening Balance',
//                        'source' => 'Bank Account',
//                        'description' => "Opening balance of the account",
//                        'debit' => 0,
//                        'credit' => $openingBalance->amount,
//                        'running_balance' => 0,
//                    ];
//                }
//
//
//                // now outgoing
//                foreach ($generalPaymentVouchers as $generalPaymentVoucher) {
//                    $bankStatement[] = [
//                        'created_at' => $generalPaymentVoucher->created_at,
//                        'account' => $generalPaymentVoucher->payingAccount,
//                        'document_number' => $generalPaymentVoucher->payment_code,
//                        'transaction_type' => 'outgoing',
//                        'source_type' => $generalPaymentVoucher->subject_category,
//                        'source' => $generalPaymentVoucher->subject_category == 'Walk In'
//                            ? $generalPaymentVoucher->name
//                            : $generalPaymentVoucher->subject->name || '',
//                        'description' => "General payment cleared",
//                        'debit' => $generalPaymentVoucher->paymentItems->sum('grand_total'),
//                        'credit' => 0,
//                        'running_balance' => 0,
//                    ];
//                }
//
//                foreach ($vendorPayments as $vendorPayment) {
//                    $bankStatement[] = [
//                        'created_at' => $vendorPayment->created_at,
//                        'account' => $vendorPayment->payingAccount,
//                        'document_number' => $vendorPayment->payment_code,
//                        'transaction_type' => 'outgoing',
//                        'source_type' => 'Vendor',
//                        'source' => $vendorPayment->vendor->name,
//                        'description' => "Vendor payment cleared",
//                        'debit' => $vendorPayment->total_paid,
//                        'credit' => 0,
//                        'running_balance' => 0,
//                    ];
//                }
//
//                foreach ($transfersFrom as $transfer) {
//                    $bankStatement[] = [
//                        'created_at' => $transfer->created_at,
//                        'account' => $transfer->fromAccount,
//                        'document_number' => $transfer->internal_transfer_code,
//                        'transaction_type' => 'outgoing',
//                        'source_type' => 'Contra Transaction',
//                        'source' => $transfer->reference_no,
//                        'description' => "Amount send viva Contra Transferred",
//                        'debit' => $transfer->amount,
//                        'credit' => 0,
//                        'running_balance' => 0,
//                    ];
//                }
//                return sizeof($bankStatement) > 0 ? collect($bankStatement)->sortByDesc('created_at')->values()->all() : [];
//            },
//            'Bank statement retrieved successfully',
//            'Bank statement retrieving failed'
//        );
//    }

    public function bankStatement(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                // Fetch the bank accounts
                if ($request->bank_account_id !== 'all' && $request->bank_account_id !== 0) {
                    $bankAccounts = BankAccount::query()
                        ->whereNotNull('account_id')
                        ->where('id', $request->bank_account_id)
                        ->get();
                } else {
                    $bankAccounts = BankAccount::query()
                        ->whereNotNull('account_id')
                        ->get();
                }

                // Define transactions
                $customerPayments = CustomerPayment::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereIn('receiving_account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                $generalReceiptVouchers = GeneralReceiptVoucher::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereIn('receiving_account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                $transfersTo = InternalTransfer::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereIn('to_account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                $openingBalances = AccountTransaction::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereRaw("description like '%Opening balance%'")
                    ->whereIn('account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                $generalPaymentVouchers = GeneralPaymentVoucher::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereIn('paying_account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                $vendorPayments = VendorPayment::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereIn('paying_account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                $transfersFrom = InternalTransfer::query()
                    ->when($request->from_date, function ($query) use ($request) {
                        $query->where('created_at', '>=', Carbon::parse($request->from_date));
                    })
                    ->when($request->to_date, function ($query) use ($request) {
                        $query->where('created_at', '<=', Carbon::parse($request->to_date));
                    })
                    ->whereIn('from_account_id', $bankAccounts->pluck('account_id'))
                    ->get();

                // Collect all transactions
                $bankStatement = [];

                foreach ($customerPayments as $payment) {
                    $bankStatement[] = [
                        'created_at' => $payment->created_at,
                        'account' => $payment->receivingAccount,
                        'document_number' => $payment->payment_code,
                        'transaction_type' => 'incoming',
                        'description' => 'Customer payment cleared',
                        'debit' => 0,
                        'credit' => $payment->total_received,
                        'running_balance' => 0,
                    ];
                }

                foreach ($generalReceiptVouchers as $voucher) {
                    $bankStatement[] = [
                        'created_at' => $voucher->created_at,
                        'account' => $voucher->receivingAccount,
                        'document_number' => $voucher->payment_code,
                        'transaction_type' => 'incoming',
                        'description' => 'General receipt cleared',
                        'debit' => 0,
                        'credit' => $voucher->paymentItems->sum('grand_total'),
                        'running_balance' => 0,
                    ];
                }

                foreach ($transfersTo as $transfer) {
                    $bankStatement[] = [
                        'created_at' => $transfer->created_at,
                        'account' => $transfer->toAccount,
                        'document_number' => $transfer->internal_transfer_code,
                        'transaction_type' => 'incoming',
                        'description' => 'Amount received via transfer',
                        'debit' => 0,
                        'credit' => $transfer->amount,
                        'running_balance' => 0,
                    ];
                }

                foreach ($openingBalances as $balance) {
                    $bankStatement[] = [
                        'created_at' => $balance->created_at,
                        'account' => $balance->account,
                        'document_number' => $balance->transaction_code,
                        'transaction_type' => 'incoming',
                        'description' => 'Opening balance',
                        'debit' => 0,
                        'credit' => $balance->amount,
                        'running_balance' => 0,
                    ];
                }

                foreach ($generalPaymentVouchers as $voucher) {
                    $bankStatement[] = [
                        'created_at' => $voucher->created_at,
                        'account' => $voucher->payingAccount,
                        'document_number' => $voucher->payment_code,
                        'transaction_type' => 'outgoing',
                        'description' => 'General payment cleared',
                        'debit' => $voucher->paymentItems->sum('grand_total'),
                        'credit' => 0,
                        'running_balance' => 0,
                    ];
                }

                foreach ($vendorPayments as $payment) {
                    $bankStatement[] = [
                        'created_at' => $payment->created_at,
                        'account' => $payment->payingAccount,
                        'document_number' => $payment->payment_code,
                        'transaction_type' => 'outgoing',
                        'description' => 'Vendor payment cleared',
                        'debit' => $payment->total_paid,
                        'credit' => 0,
                        'running_balance' => 0,
                    ];
                }

                foreach ($transfersFrom as $transfer) {
                    $bankStatement[] = [
                        'created_at' => $transfer->created_at,
                        'account' => $transfer->fromAccount,
                        'document_number' => $transfer->internal_transfer_code,
                        'transaction_type' => 'outgoing',
                        'description' => 'Amount sent via transfer',
                        'debit' => $transfer->amount,
                        'credit' => 0,
                        'running_balance' => 0,
                    ];
                }

                // Sort transactions by date
                usort($bankStatement, function ($a, $b) {
                    return strtotime($b['created_at']) <=> strtotime($a['created_at']);
                });

                // Calculate running balance
                $runningBalance = 0; // Starting balance
                foreach ($bankStatement as &$transaction) {
                    $runningBalance += $transaction['credit'] - $transaction['debit'];
                    $transaction['running_balance'] = $runningBalance;
                }

                return !empty($bankStatement) ? $bankStatement : [];
            },
            'Bank statement retrieved successfully',
            'Bank statement retrieving failed'
        );
    }
}
