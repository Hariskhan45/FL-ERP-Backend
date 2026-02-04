<?php

namespace App\Http\Controllers\API\Project;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Project\ClientType;
use Illuminate\Http\Request;

class ClientTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return ClientType::query()->get();
            },
            'Client types retrieved successfully.',
            'Failed to retrieve client types.'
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
        $request->validate([
            'name' => 'required|string|unique:client_types,name',
            'description' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () {
                return ClientType::query()->create([
                    'name' => request('name'),
                    'description' => request('description'),
                ]);
            },
            'Client type created successfully.',
            'Failed to create client type.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(ClientType $clientType)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ClientType $clientType)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ClientType $clientType)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ClientType $clientType)
    {
        //
    }
}
