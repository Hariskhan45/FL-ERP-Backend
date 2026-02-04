<?php

namespace App\Http\Controllers\API\Finance;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Finance\AccountType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AccountTypeController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->doDBTransaction(function () {
            return AccountType::with('accounts')->get();
        }, 'Account Types retrieved successfully.', 'Account Types retrieval failed.');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(function () use ($request) {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'increase_on' => 'required|in:debit,credit',
                'decrease_on' => 'required|in:debit,credit',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Generate code - increment by 100 for account type hierarchy
            $lastAccountType = AccountType::withoutGlobalScopes()->orderBy('id', 'desc')->first();
            $code = $lastAccountType ? (intval($lastAccountType->code) + 100) : '100';

            $accountType = AccountType::create([
                'name' => $request->name,
                'code' => $code,
                'increase_on' => $request->increase_on,
                'decrease_on' => $request->decrease_on,
                'description' => $request->description,
                'is_active' => $request->is_active ?? true,
            ]);

            return $accountType;
        }, 'Account Type created successfully.', 'Account Type creation failed.');
    }

    /**
     * Display the specified resource.
     */
    public function show(AccountType $accountType)
    {
        return $this->doDBTransaction(function () use ($accountType) {
            return $accountType->load('accounts');
        }, 'Account Type retrieved successfully.', 'Account Type retrieval failed.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, AccountType $accountType)
    {
        return $this->doDBTransaction(function () use ($request, $accountType) {
            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'increase_on' => 'required|in:debit,credit',
                'decrease_on' => 'required|in:debit,credit',
                'description' => 'nullable|string',
                'is_active' => 'boolean',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $accountType->update([
                'name' => $request->name,
                'increase_on' => $request->increase_on,
                'decrease_on' => $request->decrease_on,
                'description' => $request->description,
                'is_active' => $request->is_active ?? $accountType->is_active,
            ]);

            return $accountType;
        }, 'Account Type updated successfully.', 'Account Type update failed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AccountType $accountType)
    {
        return $this->doDBTransaction(function () use ($accountType) {
            $accountType->delete();
            return ['message' => 'Account Type deleted successfully.'];
        }, 'Account Type deleted successfully.', 'Account Type deletion failed.');
    }
}
