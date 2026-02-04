<?php

namespace App\Http\Controllers\API\Project;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Project\BillOfQuantityItemType;
use Illuminate\Http\Request;

class BillOfQuantityItemTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return BillOfQuantityItemType::all();
            },
            'Bill of Quantity Item Types retrieved successfully.',
            'Failed to retrieve Bill of Quantity Item Types, Please try again.'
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
            'name' => 'required|string',
            'description' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $billOfQuantityItemType = new BillOfQuantityItemType();
                $billOfQuantityItemType->item_type_code = generateCode('bill_of_quantity_item_type')['bill_of_quantity_item_type'];
                $billOfQuantityItemType->name = $request->name;
                $billOfQuantityItemType->description = request('description');
                $billOfQuantityItemType->save();

                return $billOfQuantityItemType;
            },
            'Bill of Quantity Item Type created successfully.',
            'Failed to create Bill of Quantity Item Type, Please try again.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(BillOfQuantityItemType $billOfQuantityItemType)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(BillOfQuantityItemType $billOfQuantityItemType)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, BillOfQuantityItemType $billOfQuantityItemType)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BillOfQuantityItemType $billOfQuantityItemType)
    {
        //
    }
}
