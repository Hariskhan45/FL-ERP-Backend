<?php

namespace App\Http\Controllers\API\Project;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Project\Project;
use Illuminate\Http\Request;

class ProjectController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return Project::with('client', 'projectType', 'sites')->get();
            },
            'Projects retrieved successfully.',
            'Project retrieval failed. Please try again.'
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
            'name' => 'required|string|unique:projects,name',
            'client_id' => 'required|exists:clients,id',
            'project_type_id' => 'required|exists:project_types,id',
            'project_status' => 'required|in:pending,in_progress,on_hold,completed,cancelled',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date',
            'budget' => 'nullable|numeric',
            'estimated_cost' => 'required|numeric',
            'project_sites' => 'required|array|min:1',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $project = new Project();
                $project->fill([
                    'project_code' => generateCode('project'),
                    ...$request->except(['project_sites', 'start_date', 'end_date']),
                    'start_date' => $request->start_date ? date('Y-m-d', strtotime($request->start_date)) : null,
                    'end_date' => $request->end_date ? date('Y-m-d', strtotime($request->end_date)) : null,
                ]);
                $project->save();

                $projectSites = collect($request->project_sites);
                $projectSites->each(function ($site) use ($project) {
                    $project->sites()->create($site);
                });

                return $project;
            },
            'Project created successfully.',
            'Project creation failed. Please try again.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Project $project)
    {
        return $this->doDBTransaction(
            function () use ($project) {
                return Project::with('client', 'projectType', 'sites')->find($project->id);
            },
            'Project detail retrieved successfully.',
            'Project detail retrieval failed. Please try again.'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Project $project)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Project $project)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Project $project)
    {
        //
    }
}
