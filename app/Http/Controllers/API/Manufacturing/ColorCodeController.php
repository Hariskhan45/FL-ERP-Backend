<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\ColorCategory;
use App\Models\Manufacturing\ColorCode;
use Illuminate\Http\Request;

class ColorCodeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return ColorCode::query()->with('image')->active()->orderBy('created_at', 'DESC')->get();
        }, 'Color Codes retrieved successfully.', 'Color Codes retrieval failed.');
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
                $imageId = uploadMedia($image, 'color-codes');
            } else {
                $imageId = null;
            }

            return ColorCode::query()->create([
                'image_id' => $imageId,
                'code' => $request->code,
                'code_category_id' => $request->code_category_id ?? 3,
                'name' => $request->name,
                'hex_code' => $request->hex_code,
                'is_active' => $request->is_active ?? true,
            ]);
        }, 'Color Code created successfully.', 'Color Code creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(ColorCode $colorCode)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ColorCode $colorCode)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ColorCode $colorCode)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ColorCode $colorCode)
    {
        //
    }

    public function colorCategoryList()
    {
        return $this->doDBTransaction(function () {
//            dd("triggered");
            return ColorCategory::query()->orderBy('created_at', 'DESC')->get();
        }, 'Color Categories retrieved successfully.', 'Color Categories retrieval failed.');
    }

    public function getColorsByCategory(ColorCategory $category)
    {
        return $this->doDBTransaction(function () use ($category) {
            return ColorCode::query()->where('code_category_id', $category->id)->active()->orderBy('created_at', 'DESC')->get();
        }, 'Color Codes retrieved successfully.', 'Color Codes retrieval failed.');
    }
}
