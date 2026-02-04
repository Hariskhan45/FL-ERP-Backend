<?php

namespace App\Http\Controllers\API\Sale;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Sale\CustomerType;
use Illuminate\Http\Request;

class CustomerTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return CustomerType::all();
        }, 'Customer Types retrieved successfully.', 'Customer Types retrieval failed.');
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
            return CustomerType::query()->create([
                'name' => $request->name
            ]);
        }, 'Customer Type created successfully.', 'Customer Type creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(CustomerType $customerType)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(CustomerType $customerType)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, CustomerType $customerType)
    {
        return $this->doDBTransaction(function () use ($request, $customerType) {
            $customerType->update([
                'name' => $request->name
            ]);
            return $customerType;
        }, 'Customer Type updated successfully.', 'Customer Type update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(CustomerType $customerType)
    {
        return $this->doDBTransaction(function () use ($customerType) {
            $customerType->delete();
        }, 'Customer Type deleted successfully.', 'Customer Type deletion failed.');
    }
}
