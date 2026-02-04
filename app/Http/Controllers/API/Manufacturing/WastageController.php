<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Manufacturing\WasteProduction;
use Illuminate\Http\Request;

class WastageController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                $wastage = WasteProduction::query()->get();
                $data = [];
                foreach ($wastage as $item) {
                    $production = $item->production;
                    $formulaCost = $production->productAssembly->productAssemblyItems()
                        ->where('lab_reference', $production->lab_reference)
                        ->sum('cost');
                    $wastageCost = $item->no_of_quantity * $formulaCost;
                    $data[] = [
                        'id' => $item->id,
                        'product' => $item->productAssembly->formula_name,
                        'batch_number' => $item->batch_number,
                        'quantity' => $item->no_of_quantity,
                        'wastage_cost' => $wastageCost,
                        'created_at' => $item->created_at,
                    ];
                }
                return $data;
            },
            'Waste Production retrieved successfully',
            'Waste Production could not be retrieved'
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
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(WasteProduction $wasteProduction)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(WasteProduction $wasteProduction)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, WasteProduction $wasteProduction)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(WasteProduction $wasteProduction)
    {
        //
    }
}
