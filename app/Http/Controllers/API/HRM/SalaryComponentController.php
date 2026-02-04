<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\SalaryComponent;
use Illuminate\Http\Request;

class SalaryComponentController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return SalaryComponent::query()->get();
            },
            'Salary components retrieved successfully',
            'Salary components could not be retrieved'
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
            'name' => 'required|string',
            'type' => 'required|in:earning,deduction',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $salaryComponent = new SalaryComponent();
                $salaryComponent->name = $request->name;
                $salaryComponent->type = $request->type;
                $salaryComponent->save();

                return $salaryComponent;
            },
            'Salary component created successfully',
            'Salary component could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(SalaryComponent $salaryComponent)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(SalaryComponent $salaryComponent)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, SalaryComponent $salaryComponent)
    {
        $request->validate([
            'name' => 'required|string',
            'type' => 'required|in:earning,deduction',
        ]);

        return $this->doDBTransaction(
            function () use ($request, $salaryComponent) {
                $salaryComponent->name = $request->name;
                $salaryComponent->type = $request->type;
                $salaryComponent->save();

                return $salaryComponent;
            },
            'Salary component updated successfully',
            'Salary component could not be update'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SalaryComponent $salaryComponent)
    {
        return $this->doDBTransaction(
            function () use ($salaryComponent) {
                $salaryComponent->delete();
                return response()->noContent();
            },
            'Salary component deleted successfully',
            'Salary component could not be deleted'
        );
    }

    /**
     * Remove multiple salary components in bulk.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:salary_components,id'
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                SalaryComponent::whereIn('id', $request->ids)->delete();
                return response()->noContent();
            },
            'Salary components deleted successfully',
            'Failed to delete salary components'
        );
    }
}
