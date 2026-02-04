<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\NecessaryService;
use Illuminate\Http\Request;

class NecessaryServiceController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json([
            'success' => true,
            'message' => 'Necessary service list',
            'data' => NecessaryService::query()->with('asset')->get()
        ]);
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
        $demandedService = NecessaryService::query()->create([
            'asset_id' => $request->asset_id,
            'service_code' => $request->service_code,
            'name' => $request->name,
            'estimated_cost' => $request->estimated_cost,
            'description' => $request->description,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id()
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Necessary service created successfully',
            'data' => $demandedService
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show(NecessaryService $demandedService)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(NecessaryService $demandedService)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, NecessaryService $demandedService)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(NecessaryService $demandedService)
    {
        if ($demandedService->delete()) {
            return response()->json([
                'success' => true,
                'message' => 'Necessary service deleted successfully'
            ]);
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Necessary service delete failed'
            ], 500);
        }
    }
}
