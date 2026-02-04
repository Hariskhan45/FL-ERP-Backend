<?php

namespace App\Http\Controllers\API\Asset;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Asset\Vehicle;
use Illuminate\Http\Request;

class VehicleController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return Vehicle::all();
            },
            'Vehicles retrieved successfully',
            'Failed to retrieve vehicles'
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
        return $this->doDBTransaction(function () use ($request) {
            if ($request->hasFile('image')) {
                $image = $request->file('image');
                $id = uploadMedia($image, 'vehicles');
            } else {
                $id = null;
            }

            if (Vehicle::query()->where('number_plate', $request->number_plate)->exists()) {
                throw new \Exception('Vehicle with the same number plate already exists');
            } else {
                return Vehicle::query()->create([
                    'image_id' => $id,
                    'name' => $request->name,
                    'number_plate' => $request->number_plate,
                    'make' => $request->make,
                    'model' => $request->model,
                    'created_by' => auth()->id()
                ]);
            }
        }, 'Vehicle created successfully', 'Failed to create vehicle');
    }

    /**
     * Display the specified resource.
     */
    public function show(Vehicle $vehicle)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Vehicle $vehicle)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Vehicle $vehicle)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Vehicle $vehicle)
    {
        return $this->doDBTransaction(function () use ($vehicle) {
            return $vehicle->delete();
        }, 'Vehicle deleted successfully', 'Failed to delete vehicle');
    }
}
