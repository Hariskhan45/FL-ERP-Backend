<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\Bank;
use Illuminate\Http\Request;

class BankController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Bank::query()
                ->with(['country', 'state', 'city'])
                ->active()
                ->get();
        }, 'Bank retrieved successfully.', 'Bank retrieval failed.');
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
            $data = $request->all();
            $data['is_active'] = $request->is_active ? 1 : 0;
            return Bank::query()->create($data);
        }, 'Bank created successfully.', 'Bank creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Bank $bank)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Bank $bank)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Bank $bank)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Bank $bank)
    {
        //
    }
}
