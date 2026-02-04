<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Finance\InternalTransfer;
use Illuminate\Http\Request;

class InternalTransferController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return InternalTransfer::with('fromAccount', 'toAccount')->get();
            },
            'Internal Transfers retrieved successfully.',
            'Internal Transfers retrieval failed. Please try again.'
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
        $request->validate([
            'reference_no' => 'nullable|unique:internal_transfers',
            'from_account_id' => 'required|exists:accounts,id',
            'to_account_id' => 'required|exists:accounts,id',
            'amount' => 'required|numeric|min:1',
            'description' => 'required|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $internalTransfer = InternalTransfer::query()
                    ->create([
                        'internal_transfer_code' => generateCode('internal-transfer'),
                        'reference_no' => $request->reference_no,
                        'from_account_id' => $request->from_account_id,
                        'to_account_id' => $request->to_account_id,
                        'amount' => $request->amount,
                        'description' => $request->description,
                    ]);
                $transactionNumber = generateTransactionNo();
                $this->doAccountTransaction(
                    $request->from_account_id,
                    'debit',
                    'Amount debited via internal transfer',
                    $request->amount,
                    'internal_transfer',
                    InternalTransfer::class,
                    $internalTransfer->id,
                    $transactionNumber
                );

                $this->doAccountTransaction(
                    $request->to_account_id,
                    'credit',
                    'Amount credited via internal transfer',
                    $request->amount,
                    'internal_transfer',
                    InternalTransfer::class,
                    $internalTransfer->id,
                    $transactionNumber
                );

                return $internalTransfer;
            },
            'Internal Transfer created successfully.',
            'Internal Transfer creation failed. Please try again.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(InternalTransfer $internalTransfer)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(InternalTransfer $internalTransfer)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, InternalTransfer $internalTransfer)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(InternalTransfer $internalTransfer)
    {
        //
    }
}
