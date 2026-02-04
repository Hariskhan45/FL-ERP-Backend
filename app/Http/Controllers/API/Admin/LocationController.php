<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\City;
use App\Models\Admin\Country;
use App\Models\Admin\State;

class LocationController extends BaseAPIController
{
    public function countries()
    {
        return $this->doDBTransaction(function () {
            return Country::all();
        }, 'Country List', 'Failed to retrieve country list.');
    }

    public function states($countryId)
    {
        return $this->doDBTransaction(function () use ($countryId) {
            return State::query()->where('country_id', $countryId)->get();
        }, 'State List', 'Failed to retrieve state list.');
    }

    public function cities($countryId, $stateId)
    {
        return $this->doDBTransaction(function () use ($countryId, $stateId) {
            return City::query()->where('country_id', $countryId)->where('state_id', $stateId)->get();
        }, 'City List', 'Failed to retrieve city list.');
    }
}
