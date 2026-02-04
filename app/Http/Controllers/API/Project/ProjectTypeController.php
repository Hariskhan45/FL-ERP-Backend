<?php

namespace App\Http\Controllers\API\Project;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Project\ProjectType;
use Illuminate\Http\Request;

class ProjectTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return ProjectType::query()->get();
            },
            'Project types retrieved successfully.',
            'Failed to retrieve project types.'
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
            'name' => 'required|string|unique:project_types,name',
            'description' => 'nullable|string',
        ]);

        return $this->doDBTransaction(
            function () {
                return ProjectType::query()->create([
                    'name' => request('name'),
                    'description' => request('description'),
                ]);
            },
            'Project type created successfully.',
            'Failed to create project type.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(ProjectType $projectType)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ProjectType $projectType)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ProjectType $projectType)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ProjectType $projectType)
    {
        //
    }
}
