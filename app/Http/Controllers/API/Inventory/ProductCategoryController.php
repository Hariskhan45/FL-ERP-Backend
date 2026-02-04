<?php

namespace App\Http\Controllers\API\Inventory;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\ProductCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ProductCategoryController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return ProductCategory::with(['thumbnail'])->active()->orderBy('created_at', 'DESC')->get();
        }, 'Product Categories Fetched', 'Product Categories Fetching Failed');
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
        // Validate request data
        $request->validate([
            'name' => 'required|string|max:255|unique:product_categories,name',
            'description' => 'nullable|string|max:1000',
        ]);

        return $this->doDBTransaction(function () use ($request) {
            if ($request->hasFile('image')) {
                $thumbnail = $request->file('thumbnail');
                $imageId = uploadMedia($thumbnail, 'product_category');
            } else {
                $imageId = null;
            }

            $productCategory = new ProductCategory();
            $productCategory->name = $request->name;
            $productCategory->description = $request->description;
            $productCategory->slug = Str::slug($request->name, '-' . time());
            $productCategory->country_id = $request->country_id;
            $productCategory->thumbnail_id = $imageId;
            $productCategory->is_active = $request->is_active ?? true;
            $productCategory->save();

            // Return formatted response
            return [
                'success' => true,
                'message' => 'Category created successfully',
                'data' => [
                    'id' => $productCategory->id,
                    'name' => $productCategory->name,
                    'description' => $productCategory->description,
                    'created_at' => $productCategory->created_at->toISOString(),
                    'updated_at' => $productCategory->updated_at->toISOString(),
                ]
            ];
        }, 'Product Category Created', 'Product Category Creation Failed');
    }

    /**
     * Display the specified resource.
     */
    public function show(ProductCategory $productCategory)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProductCategory $productCategory)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ProductCategory $productCategory)
    {
        return $this->doDBTransaction(function () use ($request, $productCategory) {
            if ($request->hasFile('image')) {
                $thumbnail = $request->file('thumbnail');
                $imageId = uploadMedia($thumbnail, 'product_category');
            } else {
                $imageId = $productCategory->thumbnail_id;
            }

            $productCategory->name = $request->name;
            $productCategory->slug = $request->name != $productCategory->name ? Str::slug($request->name, '-' . time()) : $productCategory->slug;
            $productCategory->country_id = $request->country_id;
            $productCategory->thumbnail_id = $imageId;
            $productCategory->is_active = $request->is_active;
            $productCategory->save();

            return $productCategory;
        }, 'Product Category Updated', 'Product Category Update Failed');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProductCategory $productCategory)
    {
        //
    }
}
