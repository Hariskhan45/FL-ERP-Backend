<?php

namespace App\Http\Controllers\API\Manufacturing;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Manufacturing\ColorCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class BaseColorCategoryController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return ColorCategory::select('id', 'name', 'description', 'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at')
                ->orderBy('created_at', 'DESC')
                ->get();
        }, 'Base Color Categories retrieved successfully.', 'Base Color Categories retrieval failed.');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:color_categories,name',
            'description' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors(), 422);
        }

        return $this->doDBTransaction(function () use ($request) {
            $colorCategory = new ColorCategory();
            $colorCategory->name = $request->name;
            $colorCategory->description = $request->description ?? null;
            $colorCategory->is_active = true;
            $colorCategory->created_by = auth()->id();
            $colorCategory->updated_by = auth()->id();
            $colorCategory->save();

            return [
                'success' => true,
                'message' => 'Base Color Category created successfully.',
                'data' => [
                    'id' => $colorCategory->id,
                    'name' => $colorCategory->name,
                    'description' => $colorCategory->description,
                    'is_active' => $colorCategory->is_active,
                    'created_by' => $colorCategory->created_by,
                    'updated_by' => $colorCategory->updated_by,
                    'created_at' => $colorCategory->created_at,
                    'updated_at' => $colorCategory->updated_at,
                ]
            ];
        }, 'Base Color Category created successfully.', 'Base Color Category creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $colorCategory = ColorCategory::select('id', 'name', 'description', 'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at')
                ->findOrFail($id);
            
            return $colorCategory;
        }, 'Base Color Category retrieved successfully.', 'Base Color Category not found.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255|unique:color_categories,name,' . $id,
            'description' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation Error.', $validator->errors(), 422);
        }

        return $this->doDBTransaction(function () use ($request, $id) {
            $colorCategory = ColorCategory::findOrFail($id);
            $colorCategory->name = $request->name;
            $colorCategory->description = $request->description;
            $colorCategory->updated_by = auth()->id();
            $colorCategory->save();

            return [
                'success' => true,
                'message' => 'Base Color Category updated successfully.',
                'data' => [
                    'id' => $colorCategory->id,
                    'name' => $colorCategory->name,
                    'description' => $colorCategory->description,
                    'is_active' => $colorCategory->is_active,
                    'created_by' => $colorCategory->created_by,
                    'updated_by' => $colorCategory->updated_by,
                    'created_at' => $colorCategory->created_at,
                    'updated_at' => $colorCategory->updated_at,
                ]
            ];
        }, 'Base Color Category updated successfully.', 'Base Color Category update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        return $this->doDBTransaction(function () use ($id) {
            $colorCategory = ColorCategory::findOrFail($id);
            
            // Check if category is being used by any color codes
            $colorCodesCount = $colorCategory->colors()->count();
            if ($colorCodesCount > 0) {
                return $this->sendError('Cannot delete category.', [
                    'message' => 'This color category is being used by ' . $colorCodesCount . ' color code(s). Please remove or reassign them first.'
                ], 422);
            }
            
            $colorCategory->delete();
            
            return [
                'success' => true,
                'message' => 'Base Color Category deleted successfully.',
                'data' => null
            ];
        }, 'Base Color Category deleted successfully.', 'Base Color Category deletion failed.');
    }
}