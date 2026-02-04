<?php

namespace App\Http\Controllers\API\Asset;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Asset\Asset;
use Illuminate\Http\Request;

class AssetController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Asset::all();
        }, 'Asset retrieved successfully.', 'Asset retrieval failed.');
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
                $file = $request->file('image');
                $imageId = uploadMedia($file, 'assets');
            } else {
                $imageId = null;
            }

            return Asset::query()->create([
                'name' => $request->name,
                'code' => $request->code,
                'description' => $request->description,
                'image_id' => $imageId,
                'status' => $request->status,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id()
            ]);
        }, 'Asset created successfully.', 'Asset creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Asset $asset)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Asset $asset)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Asset $asset)
    {
        return $this->doDBTransaction(function () use ($request, $asset) {
            if ($request->hasFile('image')) {
                $file = $request->file('image');
                $imageId = uploadMedia($file, 'assets');
            } else {
                $imageId = $asset->image_id;
            }

            $asset->update([
                'name' => $request->name,
                'code' => $request->code,
                'description' => $request->description,
                'image_id' => $imageId,
                'status' => $request->status,
                'updated_by' => auth()->id()
            ]);

            return $asset;
        }, 'Asset updated successfully.', 'Asset update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Asset $asset)
    {
        if ($asset->delete()) {
            return response()->json([
                'success' => true,
                'message' => 'Asset deleted successfully'
            ], 200);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Asset could not be deleted'
            ], 500);
        }
    }
}
