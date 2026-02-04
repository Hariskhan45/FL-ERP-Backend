<?php

namespace App\Http\Controllers\API\Sale;

use App\Enums\EventTypeEnum;
use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountingConfiguration;
use App\Models\Finance\BankAccount;
use App\Models\General\ContactPerson;
use App\Models\General\Credit;
use App\Models\HRM\Address;
use App\Models\Sale\Customer;
use App\Models\Sale\CustomerType;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CustomerController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return Customer::query()
                ->with('customerType', 'addresses', 'contactPersons', 'createdBy', 'updatedBy', 'bankAccounts')
                ->get();
        }, 'Customers retrieved successfully.', 'Customers retrieval failed.');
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
        return $this->doDBTransaction(function () use ($request) {

            $transactionNumber = generateTransactionNo();
            $retainedEarningAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'general')
                ->where('name', 'retained_earning_account_id')
                ->first();
            if (!$retainedEarningAccount) {
                throw new \Exception('Retained earning account not found.');
            }

            $accountReceivableAccount = AccountingConfiguration::query()
                ->where('accounting_category', 'sales')
                ->where('name', 'receivable_account_id')
                ->first();
            if (!$accountReceivableAccount) {
                throw new \Exception('Account receivable account not found.');
            }

            $customer = Customer::query()->create([
                'customer_code' => generateCode('customer')['customer'],
                'customer_type_id' => $request->customer_type_id,
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'opening_balance' => $request->opening_balance,
                'due_in_days' => $request->due_in_days,
                'tax_registration' => $request->tax_registration,
                'website' => $request->website,
                'credit_limit' => $request->credit_limit,
                'allow_invoice_more_than_credit' => $request->allow_invoice_more_than_credit ? 1 : 0,
                'is_vendor' => $request->is_vendor ? 1 : 0,
                'is_active' => $request->status ? 1 : 0,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id()
            ]);

            $addresses = collect($request->addresses);
            $contactPersons = collect($request->contact_persons);
            $bankAccounts = collect($request->bank_accounts);

            $addresses->each(function ($address) use ($customer) {
                $addressModel = new Address([
                        'relation_id' => $customer->id,
                        'relation_type' => 2,
                        'is_active' => 1,
                    ] + $address); // Assuming $address is an array of attributes
                $addressModel->save(); // This will save the model to the database
            });

            $contactPersons->each(function ($contactPerson) use ($customer) {
                if (isset($contactPerson['image'])) {
                    $image = $contactPerson['image'];
                    $imageId = uploadMedia($image, 'contact-persons');
                } else {
                    $imageId = null;
                }
                $contactPersonModel = new ContactPerson([
                    'relation_id' => $customer->id,
                    'relation_type' => 2,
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

            $bankAccounts->each(function ($bankAccount) use ($customer) {
                $bankAccountModel = new BankAccount([
                        'account_of_id' => $customer->id,
                        'account_of' => 2,
                        'is_active' => 1,
                    ] + $bankAccount);
                $bankAccountModel->save();
            });

            if ($request->opening_balance > 0) {
                Credit::query()->create([
                    "source_type" => Customer::class,
                    "source_id" => $customer->id,
                    "credit_through" => "customer",
                    "amount" => $request->opening_balance,
                    "type" => "added",
                    "transaction_through" => "opening_balance",
                ]);


                $this->doAccountTransaction(
                    $retainedEarningAccount->account_id,
                    $retainedEarningAccount->increase,
                    'Opening balance of customer credited',
                    $request->opening_balance,
                    'customer',
                    Customer::class,
                    $customer->id,
                    $transactionNumber
                );

                $this->doAccountTransaction(
                    $accountReceivableAccount->account_id,
                    $accountReceivableAccount->increase,
                    'Opening balance of customer debited',
                    $request->opening_balance,
                    'customer',
                    Customer::class,
                    $customer->id,
                    $transactionNumber
                );
            }

            return $customer;
        }, 'Customer created successfully.', 'Customer creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Customer $customer)
    {
        return $this->doDBTransaction(function () use ($customer) {
            return Customer::query()
                ->with(['customerType', 'addresses', 'documents', 'contactPersons', 'createdBy', 'updatedBy', 'bankAccounts'])
                ->find($customer->id);
        }, 'Customer retrieved successfully.', 'Customer retrieval failed.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Customer $customer)
    {
        return $this->doDBTransaction(function () use ($customer) {
            return Customer::query()
                ->with(['customerType', 'addresses', 'contactPersons', 'createdBy', 'updatedBy', 'bankAccounts'])
                ->find($customer->id);
        }, 'Customer retrieved successfully.', 'Customer retrieval failed.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Customer $customer)
    {
        return $this->doDBTransaction(function () use ($request, $customer) {
            $customer->update([
                'customer_type_id' => $request->customer_type_id,
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'opening_balance' => $request->opening_balance,
                'due_in_days' => $request->due_in_days,
                'tax_registration' => $request->tax_registration,
                'website' => $request->website,
                'credit_limit' => $request->credit_limit,
                'allow_invoice_more_than_credit' => $request->allow_invoice_more_than_credit ? 1 : 0,
                'is_vendor' => $request->is_vendor ? 1 : 0,
                'is_active' => $request->status ? 1 : 0,
                'updated_by' => auth()->id()
            ]);


            // Update addresses
            $addresses = $request->addresses ? $request->addresses : [];
            if (sizeof($addresses) > 0) {
                $existingAddressIds = $customer->addresses()->pluck('id')->toArray();
                $newAddressIds = array_filter(array_column($addresses, 'id'), function ($id) {
                    return $id != 0;
                });
                $addressesToDelete = array_diff($existingAddressIds, $newAddressIds);

                foreach ($addresses as $address) {
                    if ($address['id'] != 0) {
                        Address::query()->find($address['id'])->update($address);
                    } else {
                        $customer->addresses()->create($address);
                    }
                }

                Address::destroy($addressesToDelete);
            }


            // Update contact persons
            $contactPersons = $request->contact_persons ? $request->contact_persons : [];
            if (sizeof($contactPersons) > 0) {
                $existingContactIds = $customer->contactPersons()->pluck('id')->toArray();
                $newContactIds = array_filter(array_column($contactPersons, 'id'), function ($id) {
                    return $id != 0;
                });
                $contactsToDelete = array_diff($existingContactIds, $newContactIds);

                foreach ($contactPersons as $contact) {
                    if ($contact['id'] != 0) {
                        ContactPerson::query()->find($contact['id'])->update($contact);
                    } else {
                        $customer->contactPersons()->create($contact);
                    }
                }

                ContactPerson::destroy($contactsToDelete);
            }


            // Update bank accounts
            $accounts = $request->bank_accounts ? $request->bank_accounts : [];
            if (sizeof($accounts) > 0) {
                $existingBankAccountIds = $customer->bankAccounts()->pluck('id')->toArray();
                $newBankAccountIds = array_filter(array_column($accounts, 'id'), function ($id) {
                    return $id != 0;
                });
                $bankAccountsToDelete = array_diff($existingBankAccountIds, $newBankAccountIds);

                foreach ($accounts as $bankAccount) {
                    if ($bankAccount['id'] != 0) {
                        BankAccount::query()->find($bankAccount['id'])->update($bankAccount);
                    } else {
                        $customer->bankAccounts()->create($bankAccount);
                    }
                }

                BankAccount::destroy($bankAccountsToDelete);
            }

            return $customer;
        }, 'Customer updated successfully.', 'Customer update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Customer $customer)
    {
        return $this->doDBTransaction(function () use ($customer) {
            if ($customer->delete()) {
                $customer->addresses()->delete();
                $customer->contactPersons()->delete();
                $customer->bankAccounts()->delete();
            }
        }, 'Customer deleted successfully.', 'Customer deletion failed.');
    }

    public function printCustomers(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $customers = Customer::query()
                ->with('customerType', 'addresses', 'contactPersons', 'createdBy', 'updatedBy', 'bankAccounts')
                ->whereIn('id', $request->ids)
                ->get();

            if ($request->type === 'label') {
                $message = 'Customer Label Printed';
                $event = EventTypeEnum::PRINT_LABEL->value;
            } else {
                $message = 'Customer Detail Printed';
                $event = EventTypeEnum::PRINTED->value;
            }

            foreach ($customers as $customer) {
                $this->recordActivity($customer, $message, $event);
            }
            return $customers;
        }, 'Customers retrieved successfully.', 'Customers retrieval failed.');
    }

    public function updateCreditLimit(Request $request, Customer $customer)
    {
        return $this->doDBTransaction(function () use ($request, $customer) {
            $customer->update([
                'credit_limit' => $request->credit_limit,
                'allow_invoice_more_than_credit' => $request->allow_invoice_more_than_credit ? 1 : 0,
            ]);

            return $customer;
        }, 'Customer credit limit updated successfully.', 'Customer credit limit update failed.');
    }

  	public function updateCustomerData(Request $request, Customer $customer)
    {
        return $this->doDBTransaction(function () use ($request, $customer) {
          	return $customer->update([$request->key => $request->value]);
        },  'Customer data updated', 'Customer data update failed');
    }

    /**
     * Search for walk-in customers by name or phone
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function searchWalkIn(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $query = $request->query('query', '');
            
            if (empty($query) || strlen($query) < 3) {
                return [];
            }
            
            // Find the customer type ID for walk-in customers
            $walkInCustomerType = CustomerType::where('name', 'Walk-in')
                ->orWhere('name', 'walk-in')
                ->first();
                
            $walkInTypeId = $walkInCustomerType ? $walkInCustomerType->id : null;
            
            // Build the query
            $customerQuery = Customer::where(function($q) use ($query) {
                $q->where('name', 'like', '%' . $query . '%')
                  ->orWhere('phone', 'like', '%' . $query . '%');
            });
            
            // Filter by walk-in type if found
            if ($walkInTypeId) {
                $customerQuery->where('customer_type_id', $walkInTypeId);
            }
            
            return $customerQuery->limit(10)->get();
        }, 'Walk-in customers retrieved successfully', 'Failed to retrieve walk-in customers');
    }
}
