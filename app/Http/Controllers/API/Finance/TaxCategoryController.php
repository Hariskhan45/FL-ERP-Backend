<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\TaxCategory;
use Illuminate\Http\Request;

class TaxCategoryController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return TaxCategory::all();
        }, 'Tax Categories Fetched', 'Tax Categories Fetching Failed');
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
    public function show(TaxCategory $taxCategory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(TaxCategory $taxCategory)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, TaxCategory $taxCategory)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(TaxCategory $taxCategory)
    {
        //
    }
}
