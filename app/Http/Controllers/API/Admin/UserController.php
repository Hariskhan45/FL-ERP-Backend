<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\User;
use App\Models\UserLoginRule;
use Carbon\Carbon;
use Illuminate\Http\Request;

class UserController extends BaseAPIController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = User::query()
                    ->with('roles', 'employee')
                    ->where('company_id', auth()->user()->company_id)
                    ->where('branch_id', auth()->user()->branch_id);

                // Search by name or email
                if ($request->search) {
                    $query->where(function ($q) use ($request) {
                        $q->where('name', 'like', '%' . $request->search . '%')
                            ->orWhere('email', 'like', '%' . $request->search . '%');
                    });
                }

                // Filter by status
                if ($request->has('is_active')) {
                    $query->where('is_active', $request->is_active);
                }

                // Sorting
                $sortField = $request->sortField ?? 'created_at';
                $sortOrder = $request->sortOrder === 'asc' ? 'asc' : 'desc';
                $query->orderBy($sortField, $sortOrder);

                // Pagination
                $limit = $request->limit ?? 10;
                $page = $request->page ?? 1;
                
                $total = $query->count();
                $users = $query->offset(($page - 1) * $limit)
                    ->limit($limit)
                    ->get();

                return [
                    'data' => $users,
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit
                ];
            },
            'Users retrieved successfully',
            'Failed to retrieve users'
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
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'name' => 'required|string|max:255',
                    'email' => 'required|email|unique:users,email',
                    'password' => 'required|string|min:6|confirmed',
                    'is_active' => 'boolean',
                    'roles' => 'array'
                ]);

                $user = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                    'is_active' => $validated['is_active'] ?? true,
                    'company_id' => auth()->user()->company_id,
                    'branch_id' => auth()->user()->branch_id
                ]);

                if (isset($validated['roles']) && is_array($validated['roles'])) {
                    $user->syncRoles($validated['roles']);
                }

                $user->load('roles');
                return $user;
            },
            'User created successfully',
            'Failed to create user'
        );
    }

    /**
     * Display the specified resource.
     */
    public function show(User $user)
    {
        return $this->doDBTransaction(
            function () use ($user) {
                $user->load('roles', 'employee', 'loginRules');
                return $user;
            },
            'User retrieved successfully',
            'Failed to retrieve user'
        );
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, User $user)
    {
        return $this->doDBTransaction(
            function () use ($request, $user) {
                $validated = $request->validate([
                    'name' => 'required|string|max:255',
                    'email' => 'required|email|unique:users,email,' . $user->id,
                    'password' => 'nullable|string|min:6|confirmed',
                    'is_active' => 'boolean',
                    'roles' => 'array'
                ]);

                $updateData = [
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'is_active' => $validated['is_active'] ?? $user->is_active
                ];

                if ($validated['password'] ?? null) {
                    $updateData['password'] = $validated['password'];
                }

                $user->update($updateData);

                if (isset($validated['roles']) && is_array($validated['roles'])) {
                    $user->syncRoles($validated['roles']);
                }

                $user->load('roles');
                return $user;
            },
            'User updated successfully',
            'Failed to update user'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        return $this->doDBTransaction(
            function () use ($user) {
                $user->delete();
            },
            'User deleted successfully',
            'Failed to delete user'
        );
    }

    /**
     * Reset user password (admin action).
     */
    public function resetPassword(Request $request, User $user)
    {
        return $this->doDBTransaction(
            function () use ($request, $user) {
                $validated = $request->validate([
                    'password' => 'required|string|min:6|confirmed',
                ]);

                $user->update([
                    'password' => $validated['password'],
                ]);

                return $user->only(['id', 'name', 'email']);
            },
            'Password reset successfully',
            'Failed to reset password'
        );
    }

    /**
     * Toggle user active status.
     */
    public function toggleActive(User $user)
    {
        return $this->doDBTransaction(
            function () use ($user) {
                $user->update(['is_active' => !$user->is_active]);
                $user->load('roles');
                return $user;
            },
            'User status updated successfully',
            'Failed to update user status'
        );
    }

    public function handleFavouritePlugin(Request $request)
    {
        $user = User::query()->find($request->user_id);
        if (!$user) {
            return $this->sendError('User not found');
        }
        if ($request->type === 'add') {
            $user->favouritePlugins()->create([
                'plugin_id' => $request->plugin_id
            ]);
        } else {
            $user->favouritePlugins()->where('plugin_id', $request->plugin_id)->delete();
        }
        return $this->sendSuccess('Favourite plugin updated successfully');
    }

    public function getUserLoginRules(User $user)
    {
        return $this->doDBTransaction(
            function () use ($user) {
                return UserLoginRule::query()->where('user_id', $user->id)->get();
            },
            'Login rules fetched successfully',
            'Failed to fetch login rules'
        );
    }

    public function storeUserLoginRule(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $user = User::query()->find($request->user_id);
                if (!$user) {
                    return $this->sendError('User not found');
                }
                if (isset($request->id)) {
                    $rule = $user->loginRules()->find($request->id);
                    if (!$rule) {
                        return $this->sendError('Login rule not found');
                    }
                    $rule->update([
                        'rule_name' => $request->rule_name,
                        'week_days' => $request->week_days,
                        'ip_address' => $request->ip_address,
                        'start_time' => Carbon::parse($request->start_time)->format('H:i:s'),
                        'end_time' => Carbon::parse($request->end_time)->format('H:i:s'),
                        'is_active' => $request->is_active
                    ]);
                } else {
                    $rule = $user->loginRules()->create([
                        'rule_name' => $request->rule_name,
                        'week_days' => $request->week_days,
                        'ip_address' => $request->ip_address,
                        'start_time' => Carbon::parse($request->start_time)->format('H:i:s'),
                        'end_time' => Carbon::parse($request->end_time)->format('H:i:s'),
                        'is_active' => $request->is_active
                    ]);
                }
            },
            'Login rule saved successfully',
            'Failed to save login rule'
        );
    }

    public function deleteLoginRule(UserLoginRule $rule)
    {
        return $this->doDBTransaction(
            function () use ($rule) {
                $rule->delete();
            },
            'Login rule deleted successfully',
            'Failed to delete login rule'
        );
    }
}
