<?php

namespace App\Http\Controllers\API\Purchase;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\BankAccount;
use App\Models\General\Credit;
use App\Models\Purchase\Vendor;
use Illuminate\Http\Request;

class VendorController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Vendor::query()->with(['thumbnail', 'bankAccounts', 'vendorType', 'addresses', 'representatives', 'country', 'state', 'city'])->get();
        }, 'Vendors Fetched', 'Vendors Fetching Failed');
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
        return $this->doDBTransaction(
            function () use ($request) {

                $retainedEarningAccount = AccountingConfiguration::query()
                    ->where('accounting_category', 'general')
                    ->where('name', 'retained_earning_account_id')
                    ->first();
                if (!$retainedEarningAccount) {
                    throw new \Exception('Retained earning account not found.');
                }

                $accountPayable = AccountingConfiguration::query()
                    ->where('accounting_category', 'purchases')
                    ->where('name', 'payable_account_id')
                    ->first();
                if (!$accountPayable) {
                    throw new \Exception('Account payable account not found.');
                }

                if ($request->hasFile('image')) {
                    $image = $request->file('image');
                    $id = uploadMedia($image, 'vendors');
                } else {
                    $id = null;
                }

                $vendor = Vendor::query()->create([
                    'vendor_number' => $request->vendor_number,
                    'vendor_type_id' => $request->vendor_type_id,
                    'name' => $request->name,
                    'opening_balance' => $request->opening_balance,
                    'due_in_days' => $request->due_in_days,
                    'payment_terms_in_days' => $request->payment_terms_in_days,
                    'website_url' => $request->website_url,
                    'tax_reg_no' => $request->tax_reg_no,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'country_id' => $request->country_id,
                    'state_id' => $request->state_id,
                    'city_id' => $request->city_id,
                    'postal_code' => $request->postal_code,
                    'image_id' => $id,
                    'is_active' => $request->is_active ? 1 : 0
                ]);

                $address = $request->addresses;
                if ($address) {
                    foreach ($address as $key => $value) {
                        $vendor->addresses()->create([
                            'address_type' => $value['address_type'],
                            'postal_code' => $value['postal_code'],
                            'address' => $value['address'],
                            'country_id' => $value['country_id'],
                            'state_id' => $value['state_id'],
                            'city_id' => $value['city_id'],
                            'is_active' => $value['is_active'] ? 1 : 0
                        ]);
                    }
                }

                $representative = $request->representatives;
                if ($representative) {
                    foreach ($representative as $key => $value) {
                        if (isset($value['image'])) {
                            $id = uploadMedia($value['image'], 'vendors/representatives');
                        } else {
                            $id = null;
                        }
                        $vendor->representatives()->create([
                            'name' => $value['name'],
                            'phone' => $value['phone'],
                            'email' => $value['email'],
                            'image_id' => $id,
                            'country_id' => $value['country_id'],
                            'state_id' => $value['state_id'],
                            'city_id' => $value['city_id'],
                            'address' => $value['address'],
                            'postal_code' => $value['postal_code'],
                            'is_active' => $value['is_active'] ? 1 : 0
                        ]);
                    }
                }

                $bank_accounts = $request->bank_accounts;
                if ($bank_accounts) {
                    $bankDetail = new BankAccount();
                    foreach ($bank_accounts as $key => $value) {
                        $bankDetail->bank_id = $value['bank_id'];
                        $bankDetail->account_name = $value['account_name'];
                        $bankDetail->account_number = $value['account_number'];
                        $bankDetail->currency_id = $value['currency_id'];
                        $bankDetail->iban = $value['iban'];
                        $bankDetail->account_of = 1;
                        $bankDetail->account_of_id = $vendor->id;
                        $bankDetail->is_active = $value['is_active'] ? 1 : 0;
                        $bankDetail->save();
                    }
                }

                if ($request->opening_balance > 0) {

                    Credit::query()->create([
                        "source_type" => Vendor::class,
                        "source_id" => $vendor->id,
                        "credit_through" => "vendor",
                        "amount" => $request->opening_balance,
                        "type" => "added",
                        "transaction_through" => "opening_balance",
                    ]);

                    $this->doAccountTransaction(
                        $retainedEarningAccount->account_id,
                        $retainedEarningAccount->decrease,
                        'Opening balance of vendor debited',
                        $request->opening_balance,
                        'vendor',
                        Vendor::class,
                        $vendor->id
                    );

                    $this->doAccountTransaction(
                        $accountPayable->account_id,
                        $accountPayable->increase,
                        'Opening balance of vendor credited',
                        $request->opening_balance,
                        'vendor',
                        Vendor::class,
                        $vendor->id
                    );
                }
                return $vendor;
            },
            'Vendor created successfully',
            'Failed to create vendor'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(Vendor $vendor)
    {
        return $this->doDBTransaction(
            function () use ($vendor) {
                return Vendor::query()->with(['thumbnail', 'documents', 'bankAccounts', 'vendorType', 'addresses', 'representatives', 'country', 'state', 'city'])->active()->find($vendor->id);
            },
            'Vendor details fetched successfully',
            'Failed to fetch vendor details'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Vendor $vendor)
    {
        return $this->doDBTransaction(
            function () use ($vendor) {
                return Vendor::query()->with(['thumbnail', 'bankAccounts', 'vendorType', 'addresses', 'representatives', 'country', 'state', 'city'])->active()->find($vendor->id);
            },
            'Vendor details fetched successfully',
            'Failed to fetch vendor details'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Vendor $vendor)
    {
        return $this->doDBTransaction(
            function () use ($request, $vendor) {
                if ($request->hasFile('image')) {
                    $image = $request->file('image');
                    $id = uploadMedia($image, 'vendors');
                } else {
                    $id = $vendor->image_id;
                }

                $vendor->update([
                    'vendor_number' => $request->vendor_number,
                    'vendor_type_id' => $request->vendor_type_id,
                    'name' => $request->name,
                    'opening_balance' => $request->opening_balance,
                    'due_in_days' => $request->due_in_days,
                    'payment_terms_in_days' => $request->payment_terms_in_days,
                    'website_url' => $request->website_url,
                    'tax_reg_no' => $request->tax_reg_no,
                    'email' => $request->email,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'country_id' => $request->country_id,
                    'state_id' => $request->state_id,
                    'city_id' => $request->city_id,
                    'postal_code' => $request->postal_code,
                    'image_id' => $id,
                    'is_active' => $request->is_active ? 1 : 0
                ]);

                $address = $request->addresses ?? [];
                if (sizeof($address) > 0) {
                    foreach ($address as $key => $value) {
                        $vendor->addresses()->updateOrCreate([
                            'id' => $value['id']
                        ],
                            [
                                'address_type' => $value['address_type'],
                                'postal_code' => $value['postal_code'],
                                'address' => $value['address'],
                                'country_id' => $value['country_id'],
                                'state_id' => $value['state_id'],
                                'city_id' => $value['city_id'],
                                'is_active' => $value['is_active'] ? 1 : 0
                            ]);
                    }
                }

                $representative = $request->representatives ?? [];
                if (sizeof($representative) > 0) {
                    foreach ($representative as $key => $value) {
                        if (isset($value['image'])) {
                            $id = uploadMedia($value['image'], 'vendors/representatives');
                        } else {
                            $id = null;
                        }
                        $vendor->representatives()->updateOrCreate([
                            'id' => $value['id']
                        ], [
                            'name' => $value['name'],
                            'phone' => $value['phone'],
                            'email' => $value['email'],
                            'image_id' => $id,
                            'country_id' => $value['country_id'],
                            'state_id' => $value['state_id'],
                            'city_id' => $value['city_id'],
                            'address' => $value['address'],
                            'postal_code' => $value['postal_code'],
                            'is_active' => $value['is_active'] ? 1 : 0
                        ]);
                    }
                }

                $bank_accounts = $request->bank_accounts ?? [];
                if (sizeof($bank_accounts) > 0) {
                    foreach ($bank_accounts as $key => $value) {
                        $vendor->bankAccounts()->updateOrCreate([
                            'id' => $value['id']
                        ], [
                            'bank_id' => $value['bank_id'],
                            'account_name' => $value['account_name'],
                            'account_number' => $value['account_number'],
                            'currency_id' => $value['currency_id'],
                            'iban' => $value['iban'],
                            'account_of' => 1,
                            'is_active' => $value['is_active'] ? 1 : 0
                        ]);
                    }
                }
                return $vendor;
            },
            'Vendor updated successfully',
            'Failed to update vendor'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $vendors = Vendor::query()->whereIn('id', $request->ids)->get();
                foreach ($vendors as $vendor) {
                    $vendor->addresses()->delete();
                    $vendor->representatives()->delete();
                    $vendor->bankAccounts()->delete();
                    $vendor->delete();
                }
            },
            'Vendor deleted successfully',
            'Failed to delete vendor'
        );
    }

    public function representatives(Vendor $vendor)
    {
        return $this->doDBTransaction(
            function () use ($vendor) {
                return $vendor->representatives;
            },
            'Representatives fetched successfully',
            'Failed to fetch representatives'
        );
    }

    public function printVendors(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $vendors = Vendor::query()
                    ->with(['thumbnail', 'bankAccounts', 'vendorType', 'addresses', 'representatives', 'country', 'state', 'city'])
                    ->active()
                    ->whereIn('id', $request->ids)
                    ->get();

                if ($request->type === 'label') {
                    $message = 'Vendor Label Printed';
                    $event = EventTypeEnum::PRINT_LABEL->value;
                } else {
                    $message = 'Vendor Detail Printed';
                    $event = EventTypeEnum::PRINTED->value;
                }

                foreach ($vendors as $vendor) {
                    $this->recordActivity($vendor, $message, $event);
                }
                return $vendors;
            },
            'Vendors fetched successfully',
            'Failed to fetch vendors'
        );
    }

    /**
     * Check if vendor name already exists
     */
    public function checkVendorName(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $name = $request->get('name');
                $excludeId = $request->get('exclude_id');
                
                if (!$name) {
                    throw new \Exception('Vendor name is required.');
                }

                $query = Vendor::where('name', $name);
                
                if ($excludeId) {
                    $query->where('id', '!=', $excludeId);
                }
                
                $exists = $query->exists();
                
                return [
                    'exists' => $exists,
                    'message' => $exists ? 'Vendor name already exists' : 'Vendor name is available'
                ];
            },
            'Vendor name check completed',
            'Failed to check vendor name'
        );
    }
}
