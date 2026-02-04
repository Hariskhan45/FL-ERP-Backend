<?php

namespace App\Http\Controllers\API\Project;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Project\BillOfQuantity;
use Illuminate\Http\Request;

class BillOfQuantityController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return BillOfQuantity::query()->get();
            },
            'Bill of Quantities fetched successfully.',
            'Failed to fetch Bill of Quantities.'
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
            'name' => 'nullable|string',
            'reference_number' => 'nullable|unique:bill_of_quantities',
            'bill_quantity_date' => 'required|date',
            'project_id' => 'required|exists:projects,id',
            'client_id' => 'required|exists:clients,id',
            'client_contact_person_id' => 'required|numeric',
            'consultant_id' => 'required|exists:consultants,id',
            'consultant_contact_person_id' => 'required|numeric',
            'description' => 'nullable|string',
            'items' => 'required|array',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $billOfQuantity = BillOfQuantity::query()->create([
                    'bill_of_quantity_code' => generateCode('bill_of_quantity'),
                    ...$request->except('items'),
                    'status' => 'pending',
                ]);

                $items = collect($request->items);

                foreach ($items as $item) {
                    $billOfQuantity->items()->create($item);
                }

                return $billOfQuantity;
            },
            'Failed to create Bill of Quantity.',
            'Failed to create Bill of Quantity.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(BillOfQuantity $billOfQuantity)
    {
        return $this->doDBTransaction(
            function () use ($billOfQuantity) {
                return $billOfQuantity->load(['items']);
            },
            'Bill of Quantity fetched successfully.',
            'Failed to fetch Bill of Quantity.'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(BillOfQuantity $billOfQuantity)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, BillOfQuantity $billOfQuantity)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BillOfQuantity $billOfQuantity)
    {
        //
    }
}
