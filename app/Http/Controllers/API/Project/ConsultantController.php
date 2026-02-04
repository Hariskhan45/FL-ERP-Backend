<?php

namespace App\Http\Controllers\API\Project;

use App\Http\Controllers\API\BaseAPIController;
use App\Http\Controllers\Controller;
use App\Models\Finance\BankAccount;
use App\Models\General\ContactPerson;
use App\Models\HRM\Address;
use App\Models\Project\Consultant;
use Illuminate\Http\Request;

class ConsultantController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(
            function () {
                return Consultant::with('addresses', 'contactPersons', 'bankAccounts')->active()->get();
            },
            'Consultants retrieved successfully.',
            'Consultant retrieval failed. Please try again.'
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
            'name' => 'required|string|unique:clients,name',
            'email' => 'required',
            'phone' => 'required',
            'opening_balance' => 'nullable|numeric',
            'tax_registration' => 'required',
            'website' => 'nullable|url',
            'addresses' => 'required|array|min:1',
            'bank_accounts' => 'required|array|min:1',
            'contact_persons' => 'required|array|min:1',
        ]);

        return $this->doDBTransaction(
            function () use ($request) {
                $consultant = new Consultant();
                $consultant->fill($request->except(['addresses', 'bank_accounts', 'contact_persons']));
                $consultant->save();

                $addresses = collect($request->addresses);
                $contactPersons = collect($request->contact_persons);
                $bankAccounts = collect($request->bank_accounts);

                $addresses->each(function ($address) use ($consultant) {
                    $addressModel = new Address([
                            'relation_id' => $consultant->id,
                            'relation_type' => 4,
                            'is_active' => 1,
                        ] + $address); // Assuming $address is an array of attributes
                    $addressModel->save(); // This will save the model to the database
                });

                $contactPersons->each(function ($contactPerson) use ($consultant) {
                    if (isset($contactPerson['image'])) {
                        $image = $contactPerson['image'];
                        $imageId = uploadMedia($image, 'contact-persons');
                    } else {
                        $imageId = null;
                    }
                    $contactPersonModel = new ContactPerson([
                        'relation_id' => $consultant->id,
                        'relation_type' => 4,
                        'is_active' => 1,
                        'name' => $contactPerson['name'],
                        'phone' => $contactPerson['phone'],
                        'email' => $contactPerson['email'],
                        'country_id' => $contactPerson['country_id'],
                        'state_id' => $contactPerson['state_id'],
                        'city_id' => $contactPerson['city_id'],
                        'address' => $contactPerson['address'],
                        'postal_code' => $contactPerson['postal_code'],
                        'image_id' => $imageId
                    ]);
                    $contactPersonModel->save();
                });

                $bankAccounts->each(function ($bankAccount) use ($consultant) {
                    $bankAccountModel = new BankAccount([
                            'account_of_id' => $consultant->id,
                            'account_of' => 6,
                            'is_active' => 1,
                        ] + $bankAccount);
                    $bankAccountModel->save();
                });

                if ($request->opening_balance > 0) {

                }

                return $consultant;
            },
            'Client created successfully.',
            'Client creation failed. Please try again.'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Consultant $consultant)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Consultant $consultant)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Consultant $consultant)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Consultant $consultant)
    {
        //
    }
}
