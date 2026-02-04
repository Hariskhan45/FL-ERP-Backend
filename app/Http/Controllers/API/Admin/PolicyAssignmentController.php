<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\UserPolicyAssignment;
use App\Models\Admin\Policy;
use App\Models\User;
use Illuminate\Http\Request;

class PolicyAssignmentController extends BaseAPIController
{
    /**
     * Display a listing of policy assignments.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = UserPolicyAssignment::query()
                    ->with('user', 'policy', 'assignedBy');

                // Filter by user
                if ($request->user_id) {
                    $query->where('user_id', $request->user_id);
                }

                // Filter by policy
                if ($request->policy_id) {
                    $query->where('policy_id', $request->policy_id);
                }

                // Filter by status
                if ($request->status) {
                    $query->where('status', $request->status);
                }

                // Filter by expiring soon
                if ($request->expiring_soon) {
                    $query->expiringSoon();
                }

                // Filter by expired
                if ($request->expired) {
                    $query->expired();
                }

                // Search
                if ($request->search) {
                    $query->whereHas('user', function ($q) use ($request) {
                        $q->where('name', 'like', '%' . $request->search . '%')
                            ->orWhere('email', 'like', '%' . $request->search . '%');
                    })->orWhereHas('policy', function ($q) use ($request) {
                        $q->where('name', 'like', '%' . $request->search . '%');
                    });
                }

                // Sorting
                $sortField = $request->sortField ?? 'created_at';
                $sortOrder = $request->sortOrder === 'asc' ? 'asc' : 'desc';
                $query->orderBy($sortField, $sortOrder);

                // Pagination
                $limit = $request->limit ?? 10;
                $page = $request->page ?? 1;

                $total = $query->count();
                $assignments = $query->offset(($page - 1) * $limit)
                    ->limit($limit)
                    ->get()
                    ->map(function ($assignment) {
                        // Add computed fields
                        $assignment->days_remaining = $assignment->getDaysRemaining();
                        $assignment->is_expiring_soon = $assignment->isExpiringSoon();
                        return $assignment;
                    });

                return [
                    'data' => $assignments,
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit
                ];
            },
            'Assignments retrieved successfully',
            'Failed to retrieve assignments'
        );
    }

    /**
     * Bulk assign policy to users.
     */
    public function store(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'policy_id' => 'required|exists:policies,id',
                    'user_ids' => 'required|array',
                    'user_ids.*' => 'integer',
                    'expires_at' => 'nullable|date|after:now',
                    'notes' => 'nullable|string',
                    'supervisor_id' => 'nullable|exists:users,id'
                ]);

                $policy = Policy::findOrFail($validated['policy_id']);
                $assignments = [];
                $failed = [];

                foreach ($validated['user_ids'] as $userId) {
                    try {
                        // Check if user already has this policy
                        $existing = UserPolicyAssignment::where('user_id', $userId)
                            ->where('policy_id', $validated['policy_id'])
                            ->whereNull('deleted_at')
                            ->first();

                        if ($existing) {
                            $failed[] = "User ID {$userId}: Already has this policy";
                            continue;
                        }

                        $assignment = UserPolicyAssignment::create([
                            'user_id' => $userId,
                            'policy_id' => $validated['policy_id'],
                            'assigned_by' => auth()->id(),
                            'is_active' => true,
                            'status' => 'active',
                            'assigned_at' => now(),
                            'expires_at' => $validated['expires_at'] ?? null,
                            'supervisor_id' => $validated['supervisor_id'] ?? null,
                            'notes' => $validated['notes'] ?? null
                        ]);

                        $assignments[] = $assignment;
                    } catch (\Exception $e) {
                        $failed[] = "User ID {$userId}: {$e->getMessage()}";
                    }
                }

                return [
                    'message' => count($assignments) . ' assignment(s) created successfully',
                    'assignments' => $assignments,
                    'failed' => $failed,
                    'success_count' => count($assignments),
                    'failed_count' => count($failed)
                ];
            },
            'Assignments created successfully',
            'Failed to create assignments'
        );
    }

    /**
     * Get specific assignment.
     */
    public function show(UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($assignment) {
                $assignment->load('user', 'policy', 'assignedBy', 'supervisor', 'approvals');
                $assignment->days_remaining = $assignment->getDaysRemaining();
                $assignment->is_expired = $assignment->isExpired();
                $assignment->is_expiring_soon = $assignment->isExpiringSoon();
                return $assignment;
            },
            'Assignment retrieved successfully',
            'Failed to retrieve assignment'
        );
    }

    /**
     * Update assignment (notes, supervisor, etc.).
     */
    public function update(Request $request, UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($request, $assignment) {
                $validated = $request->validate([
                    'notes' => 'nullable|string',
                    'supervisor_id' => 'nullable|exists:users,id',
                    'expires_at' => 'nullable|date',
                    'is_active' => 'nullable|boolean'
                ]);

                $assignment->update($validated);
                $assignment->load('user', 'policy', 'assignedBy', 'supervisor');
                return $assignment;
            },
            'Assignment updated successfully',
            'Failed to update assignment'
        );
    }

    /**
     * Revoke (delete) an assignment.
     */
    public function destroy(UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($assignment) {
                $assignment->update(['status' => 'revoked', 'is_active' => false]);
                $assignment->delete();
                return ['message' => 'Assignment revoked successfully'];
            },
            'Assignment revoked successfully',
            'Failed to revoke assignment'
        );
    }

    /**
     * Update expiry date.
     */
    public function updateExpiry(Request $request, UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($request, $assignment) {
                $validated = $request->validate([
                    'expires_at' => 'nullable|date'
                ]);

                // If expiry set to null, it never expires
                if ($validated['expires_at'] === null) {
                    $assignment->update(['expires_at' => null, 'status' => 'active']);
                } else {
                    $assignment->update([
                        'expires_at' => $validated['expires_at'],
                        'status' => 'active',
                        'is_active' => true
                    ]);
                }

                return [
                    'message' => 'Expiry date updated successfully',
                    'assignment' => $assignment
                ];
            },
            'Expiry date updated successfully',
            'Failed to update expiry date'
        );
    }

    /**
     * Get user's policy assignments.
     */
    public function getUserAssignments(User $user)
    {
        return $this->doDBTransaction(
            function () use ($user) {
                $assignments = UserPolicyAssignment::where('user_id', $user->id)
                    ->with('policy', 'assignedBy')
                    ->get()
                    ->map(function ($assignment) {
                        $assignment->days_remaining = $assignment->getDaysRemaining();
                        $assignment->is_expiring_soon = $assignment->isExpiringSoon();
                        return $assignment;
                    });

                // Stats
                $stats = [
                    'total' => $assignments->count(),
                    'active' => $assignments->where('status', 'active')->count(),
                    'expired' => $assignments->where('status', 'expired')->count(),
                    'expiring_soon' => $assignments->where('is_expiring_soon', true)->count()
                ];

                return [
                    'user' => $user->load('roles'),
                    'assignments' => $assignments,
                    'stats' => $stats
                ];
            },
            'User assignments retrieved successfully',
            'Failed to retrieve user assignments'
        );
    }

    /**
     * Get expiring soon assignments (next 7 days).
     */
    public function getExpiringAssignments(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = UserPolicyAssignment::expiringSoon()
                    ->with('user', 'policy', 'assignedBy')
                    ->orderBy('expires_at', 'asc');

                if ($request->company_id) {
                    $query->whereHas('policy', function ($q) use ($request) {
                        $q->where('company_id', $request->company_id);
                    });
                }

                $limit = $request->limit ?? 20;
                $page = $request->page ?? 1;

                $total = $query->count();
                $assignments = $query->offset(($page - 1) * $limit)
                    ->limit($limit)
                    ->get()
                    ->map(function ($assignment) {
                        $assignment->days_remaining = $assignment->getDaysRemaining();
                        return $assignment;
                    });

                return [
                    'data' => $assignments,
                    'total' => $total,
                    'page' => $page,
                    'limit' => $limit
                ];
            },
            'Expiring assignments retrieved successfully',
            'Failed to retrieve expiring assignments'
        );
    }

    /**
     * Renew an assignment.
     */
    public function renew(Request $request, UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($request, $assignment) {
                $validated = $request->validate([
                    'expires_at' => 'nullable|date|after:now',
                    'notes' => 'nullable|string'
                ]);

                // Get policy to check auto_renew and max_expiry_days
                $policy = $assignment->policy;

                // Calculate new expiry date
                $newExpiresAt = $validated['expires_at'] ?? null;
                if (!$newExpiresAt && $policy->max_expiry_days) {
                    $newExpiresAt = now()->addDays($policy->max_expiry_days);
                }

                $assignment->update([
                    'expires_at' => $newExpiresAt,
                    'status' => 'active',
                    'is_active' => true,
                    'renewal_count' => $assignment->renewal_count + 1,
                    'last_renewed_at' => now(),
                    'renewal_requested_at' => null,
                    'notes' => $validated['notes'] ?? $assignment->notes
                ]);

                $assignment->load('user', 'policy', 'assignedBy');
                $assignment->days_remaining = $assignment->getDaysRemaining();

                return [
                    'message' => 'Assignment renewed successfully',
                    'assignment' => $assignment
                ];
            },
            'Assignment renewed successfully',
            'Failed to renew assignment'
        );
    }

    /**
     * Revoke an assignment (soft revoke - keeps record).
     */
    public function revoke(UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($assignment) {
                $assignment->update([
                    'status' => 'revoked',
                    'is_active' => false,
                    'expired_at' => now()
                ]);

                return [
                    'message' => 'Assignment revoked successfully',
                    'assignment' => $assignment
                ];
            },
            'Assignment revoked successfully',
            'Failed to revoke assignment'
        );
    }

    /**
     * Bulk revoke assignments.
     */
    public function bulkRevoke(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'assignment_ids' => 'required|array',
                    'assignment_ids.*' => 'integer|exists:user_policy_assignments,id'
                ]);

                $count = UserPolicyAssignment::whereIn('id', $validated['assignment_ids'])
                    ->update([
                        'status' => 'revoked',
                        'is_active' => false,
                        'expired_at' => now()
                    ]);

                return [
                    'message' => "{$count} assignment(s) revoked successfully",
                    'count' => $count
                ];
            },
            'Assignments revoked successfully',
            'Failed to revoke assignments'
        );
    }

    /**
     * Request renewal for an assignment.
     */
    public function requestRenewal(UserPolicyAssignment $assignment)
    {
        return $this->doDBTransaction(
            function () use ($assignment) {
                $assignment->update([
                    'renewal_requested_at' => now(),
                    'status' => 'pending'
                ]);

                return [
                    'message' => 'Renewal requested successfully',
                    'assignment' => $assignment
                ];
            },
            'Renewal requested successfully',
            'Failed to request renewal'
        );
    }
}
