<?php

namespace App\Http\Controllers\API\Inventory;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Inventory\Unit;
use Illuminate\Http\Request;

class UnitController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Unit::query()
                ->selectRaw('id as value, name as label')
                ->active()
                ->get();
        }, 'Units retrieved successfully', 'Failed to retrieve units');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {

    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            return Unit::query()->create($request->all());
        }, 'Unit created successfully', 'Failed to create unit');
    }

    /**
     * Display the specified resource.
     */
    public function show(Unit $unit)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Unit $unit)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Unit $unit)
    {
        return $this->doDBTransaction(function () use ($request, $unit) {
            $unit->update($request->all());
            return $unit;
        }, 'Unit updated successfully', 'Failed to update unit');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Unit $unit)
    {
        //
    }
}
