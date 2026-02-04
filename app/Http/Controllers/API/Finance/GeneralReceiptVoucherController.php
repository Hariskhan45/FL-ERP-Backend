<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Account;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\GeneralReceiptVoucher;
use App\Models\Finance\TaxCategory;
use Carbon\Carbon;
use Illuminate\Http\Request;

class GeneralReceiptVoucherController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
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

            $generalReceiptVoucher = new GeneralReceiptVoucher();
            $generalReceiptVoucher->receipt_voucher_code = generateCode('general_receipt_voucher')['general_receipt_voucher'];
            $generalReceiptVoucher->reference_no = $request->reference_no;
            $generalReceiptVoucher->payment_method_id = $request->payment_method_id;
            $generalReceiptVoucher->payment_sub_method = $request->payment_sub_method;
            $generalReceiptVoucher->subject_category = $request->subject_category;
            $generalReceiptVoucher->subject_type = $request->subject_category == 'Walk In' ? null : $request->subject_type;
            $generalReceiptVoucher->subject_id = $request->subject_id;
            $generalReceiptVoucher->payment_date = $request->payment_date ? Carbon::parse($request->payment_date)->format('Y-m-d') : date('Y-m-d');
            $generalReceiptVoucher->name = $request->name;
            $generalReceiptVoucher->email = $request->email;
            $generalReceiptVoucher->phone = $request->phone;
            $generalReceiptVoucher->paying_account_id = $payingAccount->id;
            $generalReceiptVoucher->description = $request->description;
            $generalReceiptVoucher->save();

            $cheques = collect($request->cheques);

            if ($request->payment_sub_method == 'cheque') {
                foreach ($cheques as $cheque) {
                    $generalReceiptVoucher->cheques()->create([
                        'cheque_type' => 'customer',
                        'source_type' => $request->subject_type,
                        'source_id' => $request->subject_id,
                        'payment_id' => $generalReceiptVoucher->id,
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

                $generalReceiptVoucher->paymentItems()->create([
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
                    $generalReceiptVoucher->id
                );

                $subTotal += $afterDiscountTotal;
                $vatTotal += $taxAmount;
                $overAllAmount += $grandTotal;
            }

            if ($request->payment_sub_method == 'cheque') {
                $totalRequiredAmount = $overAllAmount - $vatTotal;
                $totalPaidAmount = $cheques['status']==='cleared' ? $cheques->sum('cheque_amount') : 0;
                $totalVATAmount = $cheques['status']==='cleared' ? $cheques->sum('cheque_amount') * $vatTaxCategory->rate / 100 : 0;

                if ($totalPaidAmount > 0) {
                    $this->doAccountTransaction(
                        $payingAccount->id,
                        'credit',
                        'paying account has been credited in general payment voucher',
                        $totalPaidAmount,
                        'general_payment_voucher',
                        GeneralPaymentVoucher::class,
                        $generalReceiptVoucher->id
                    );

                    if ($totalVATAmount > 0) {
                        $this->doAccountTransaction(
                            $vatInputAccount->account_id,
                            'debit',
                            'vat input account has been debited in general payment voucher',
                            $totalVATAmount,
                            'general_payment_voucher',
                            GeneralPaymentVoucher::class,
                            $generalReceiptVoucher->id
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
                        $generalReceiptVoucher->id
                    );

                    if ($vatTotal > 0) {
                        $this->doAccountTransaction(
                            $vatInputAccount->account_id,
                            'debit',
                            'vat input account has been debited in general payment voucher',
                            $vatTotal,
                            'general_payment_voucher',
                            GeneralPaymentVoucher::class,
                            $generalReceiptVoucher->id
                        );
                    }
                }
            }

            return $generalReceiptVoucher;

        }, 'General payment voucher successfully created', 'General payment voucher creation failed');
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
    public function show(GeneralReceiptVoucher $generalReceiptVoucher)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(GeneralReceiptVoucher $generalReceiptVoucher)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, GeneralReceiptVoucher $generalReceiptVoucher)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(GeneralReceiptVoucher $generalReceiptVoucher)
    {
        //
    }
}
