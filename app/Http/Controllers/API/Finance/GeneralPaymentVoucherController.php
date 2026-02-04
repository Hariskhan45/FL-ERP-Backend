<?php

namespace App\Http\Controllers\API\Finance;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\GeneralPaymentVoucher;
use App\Models\Finance\TaxCategory;
use Carbon\Carbon;
use Illuminate\Http\Request;

class GeneralPaymentVoucherController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return GeneralPaymentVoucher::query()
                ->with(['payingAccount', 'subject', 'paymentMethod'])
                ->get()
                ->map(function ($generalPaymentVoucher) {
                    $generalPaymentVoucher->amount = $generalPaymentVoucher->paymentItems->sum('grand_total');
                    return $generalPaymentVoucher;
                });
        }, 'General payment vouchers retrieved successfully.', 'General payment vouchers retrieval failed.');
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

            if ($request->paying_account_id == null) {
                throw new \Exception('Paying account is required');
            }

            $payingAccount = Account::query()->where('code', $request->paying_account_id)->first();

            $vatInputAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'purchases')
                ->where('name', 'vat_input_account_id')
                ->first();
            if (!$vatInputAccount) {
                throw new \Exception('Please select an account for vat input.');
            }
            $transactionNumber = generateTransactionNo();
            $generalPaymentVoucher = new GeneralPaymentVoucher();
            $generalPaymentVoucher->payment_voucher_code = generateCode('general_payment_voucher')['general_payment_voucher'];
            $generalPaymentVoucher->reference_no = $request->reference_no;
            $generalPaymentVoucher->payment_method_id = $request->payment_method_id;
            $generalPaymentVoucher->payment_sub_method = $request->payment_sub_method;
            $generalPaymentVoucher->subject_category = $request->subject_category;
            $generalPaymentVoucher->subject_type = $request->subject_category == 'Walk In' ? null : $request->subject_type;
            $generalPaymentVoucher->subject_id = $request->subject_id;
            $generalPaymentVoucher->payment_date = $request->payment_date ? Carbon::parse($request->payment_date)->format('Y-m-d') : date('Y-m-d');
            $generalPaymentVoucher->name = $request->name;
            $generalPaymentVoucher->email = $request->email;
            $generalPaymentVoucher->phone = $request->phone;
            $generalPaymentVoucher->paying_account_id = $payingAccount->id;
            $generalPaymentVoucher->description = $request->description;
            $generalPaymentVoucher->save();

            $cheques = collect($request->cheques);

            if ($request->payment_sub_method == 'cheque') {
                foreach ($cheques as $cheque) {
                    $generalPaymentVoucher->cheques()->create([
                        'cheque_type' => 'customer',
                        'source_type' => $request->subject_type,
                        'source_id' => $request->subject_id,
                        'payment_id' => $generalPaymentVoucher->id,
                        'cheque_name' => $cheque['cheque_name'],
                        'cheque_number' => $cheque['cheque_number'],
                        'bank_id' => $cheque['bank_id'],
                        'cheque_amount' => $cheque['cheque_amount'],
                        'cheque_date' => $cheque['cheque_date'],
                        'is_pdc' => $cheque['is_pdc'] ?? 0,
                        'status' => $cheque['status'],
                    ]);
                }
            }

            $paymentItems = collect($request->payment_items);
            $vatTaxCategory = TaxCategory::query()->where('name', 'VAT')->first();
            $subTotal = 0;
            $vatTotal = 0;
            $overAllAmount = 0;
            foreach ($paymentItems as $paymentItem) {

                $beforeTaxTotal = $paymentItem['quantity'] * $paymentItem['amount'];
                $afterDiscountTotal = $beforeTaxTotal - $paymentItem['discount'];
                $taxAmount = $paymentItem['has_tax'] == 1 ? $afterDiscountTotal * $vatTaxCategory->rate / 100 : 0;
                $grandTotal = $afterDiscountTotal + $taxAmount;

                $generalPaymentVoucher->paymentItems()->create([
                    'expanse_account_id' => $paymentItem['expanse_account_id'],
                    'payment_for' => $paymentItem['payment_for'],
                    'quantity' => $paymentItem['quantity'],
                    'amount' => $paymentItem['amount'],
                    'sub_total' => $beforeTaxTotal,
                    'discount' => $paymentItem['discount'],
                    'has_tax' => $paymentItem['has_tax'],
                    'tax_category_id' => $paymentItem['has_tax'] == 1 ? ($vatTaxCategory ? $vatTaxCategory->id : 0) : 0,
                    'tax_rate' => $paymentItem['has_tax'] == 1 ? ($vatTaxCategory ? $vatTaxCategory->rate : 0) : 0,
                    'tax_amount' => $paymentItem['has_tax'] == 1 ? $taxAmount : 0,
                    'grand_total' => $grandTotal,
                ]);

                $this->doAccountTransaction(
                    $paymentItem['expanse_account_id'],
                    'debit',
                    'expanse account has been debited in general payment voucher',
                    $grandTotal,
                    'general_payment_voucher',
                    GeneralPaymentVoucher::class,
                    $generalPaymentVoucher->id,
                    $transactionNumber
                );

                $subTotal += $afterDiscountTotal;
                $vatTotal += $taxAmount;
                $overAllAmount += $grandTotal;
            }

            if ($request->payment_sub_method == 'cheque') {
                $totalRequiredAmount = $overAllAmount - $vatTotal;
                $totalPaidAmount = $cheques['status']==='cleared' ? $cheques->sum('cheque_amount') : 0;
                $totalVATAmount = $cheques['status']==='cleared' ? $cheques->sum('cheque_amount') * $vatTaxCategory->rate / 100 : 0;
                if($totalPaidAmount>0) {
                    $this->doAccountTransaction(
                        $payingAccount->id,
                        'credit',
                        'paying account has been credited in general payment voucher',
                        $totalPaidAmount,
                        'general_payment_voucher',
                        GeneralPaymentVoucher::class,
                        $generalPaymentVoucher->id,
                        $transactionNumber
                    );
                    if($totalVATAmount>0) {
                        $this->doAccountTransaction(
                            $vatInputAccount->account_id,
                            'debit',
                            'vat input account has been debited in general payment voucher',
                            $totalVATAmount,
                            'general_payment_voucher',
                            GeneralPaymentVoucher::class,
                            $generalPaymentVoucher->id,
                            $transactionNumber
                        );
                    }
                }
            } else {
                if ($payingAccount and $overAllAmount > 0) {
                    $this->doAccountTransaction(
                        $payingAccount->id,
                        'credit',
                        'paying account has been credited in general payment voucher',
                        $overAllAmount - $vatTotal,
                        'general_payment_voucher',
                        GeneralPaymentVoucher::class,
                        $generalPaymentVoucher->id,
                        $transactionNumber
                    );

                    if ($vatTotal > 0) {
                        $this->doAccountTransaction(
                            $vatInputAccount->account_id,
                            'debit',
                            'vat input account has been debited in general payment voucher',
                            $vatTotal,
                            'general_payment_voucher',
                            GeneralPaymentVoucher::class,
                            $generalPaymentVoucher->id,
                            $transactionNumber
                        );
                    }
                }
            }

            return $generalPaymentVoucher;
        }, 'General payment voucher successfully created', 'General payment voucher creation failed');
    }

    /**
     * Display the specified resource.
     */
    public function show(GeneralPaymentVoucher $generalPaymentVoucher)
    {
        return $this->doDBTransaction(function () use ($generalPaymentVoucher) {
            return $generalPaymentVoucher->load(['payingAccount', 'subject', 'paymentMethod', 'paymentItems', 'cheques']);
        }, 'General payment voucher retrieved successfully.', 'General payment voucher retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(GeneralPaymentVoucher $generalPaymentVoucher)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, GeneralPaymentVoucher $generalPaymentVoucher)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(GeneralPaymentVoucher $generalPaymentVoucher)
    {
        //
    }

    public function printGeneralPaymentVoucher(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {

            $generalPaymentVouchers = GeneralPaymentVoucher::query()
                ->with(['payingAccount', 'subject', 'paymentMethod', 'paymentItems', 'cheques'])
                ->whereIn('id', $request->ids)
                ->get();
            if ($request->type === 'label') {
                $message = 'General Payment Voucher Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'General Payment Voucher Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($generalPaymentVouchers as $generalPaymentVoucher) {
                $this->recordActivity($generalPaymentVoucher, $message, $event);
            }

            return $generalPaymentVouchers;
        }, 'General payment voucher retrieved successfully.', 'General payment voucher retrieval failed.');
    }
}
