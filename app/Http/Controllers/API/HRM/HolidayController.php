<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\HRM\Holiday;
use Illuminate\Http\Request;

class HolidayController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return Holiday::query()->get();
            },
            'Holidays retrieved successfully',
            'Holidays could not be retrieved'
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
//        type must b in public optional
        $request->validate([
            'name' => 'required|text',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
            'type' => 'required|in:public,optional',
        ]);

        return $this->doDBTransaction(
            function () {

                $totalDays = date_diff(date_create(request('start_date')), date_create(request('end_date')))->days;

                $holiday = new Holiday();
                $holiday->name = request('name');
                $holiday->start_date = request('start_date');
                $holiday->end_date = request('end_date');
                $holiday->total_days = $totalDays;
                $holiday->description = request('description');
                $holiday->type = request('type');
                $holiday->status = 'active';
                $holiday->save();

                return $holiday;
            },
            'Holiday created successfully',
            'Holiday could not be created'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Holiday $holiday)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Holiday $holiday)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Holiday $holiday)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Holiday $holiday)
    {
        //
    }
}
