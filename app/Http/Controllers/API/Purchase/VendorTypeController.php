<?php

namespace App\Http\Controllers\API\Purchase;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Purchase\VendorType;
use Illuminate\Http\Request;

class VendorTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return VendorType::query()->get();
        }, 'Vendor Types Fetched', 'Vendor Types Fetching Failed');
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
        return $this->doDBTransaction(
            function () use ($request) {
                if (VendorType::query()->where('name', $request->name)->exists()) {
                    throw new \Exception('Vendor Type with the same name already exists');
                } else {
                    return VendorType::query()->create([
                        'name' => $request->name,
                        'description' => $request->description,
                        'is_active' => $request->is_active ?? true
                    ]);
                }
            },
            'Vendor Type Created',
            'Vendor Type Creation Failed'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(VendorType $vendorType)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(VendorType $vendorType)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, VendorType $vendorType)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(VendorType $vendorType)
    {
        //
    }
}
