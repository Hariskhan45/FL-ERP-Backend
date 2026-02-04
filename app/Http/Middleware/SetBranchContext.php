<?php

namespace App\Http\Middleware;

use App\Models\Workspace\CompanyBranch;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SetBranchContext
{
    /**
     * Handle an incoming request.
     * Reads X-Branch-Id header to override the default branch scope.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $branchId = $request->header('X-Branch-Id');

        // No header sent - use default behavior (user's own branch)
        if ($branchId === null || $branchId === '') {
            return $next($request);
        }

        $user = auth()->user();
        if (!$user) {
            return $next($request);
        }

        // Check if user has permission to switch branches
        // Use direct DB query to avoid global scope issues (ambiguous columns, circular deps)
        $hasPermission = DB::table('user_policy_assignments')
            ->join('policies', 'policies.id', '=', 'user_policy_assignments.policy_id')
            ->join('policy_permissions', 'policy_permissions.policy_id', '=', 'policies.id')
            ->join('permissions', 'permissions.id', '=', 'policy_permissions.permission_id')
            ->where('user_policy_assignments.user_id', $user->id)
            ->where('user_policy_assignments.is_active', true)
            ->where('user_policy_assignments.status', 'active')
            ->where('permissions.name', 'admin.branches.switch')
            ->where('policies.is_active', true)
            ->where(function ($q) {
                $q->whereNull('user_policy_assignments.expires_at')
                    ->orWhere('user_policy_assignments.expires_at', '>', now());
            })
            ->exists();

        if (!$hasPermission) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to switch branches.'
            ], 403);
        }

        $branchId = (int) $branchId;

        if ($branchId === 0) {
            // "All Branches" - skip branch filtering (company scope still applies)
            $request->attributes->set('active_branch_id', 0);
        } else {
            // Specific branch - validate it belongs to user's company
            $branch = CompanyBranch::where('id', $branchId)
                ->where('company_id', $user->company_id)
                ->first();

            if (!$branch) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid branch or branch does not belong to your company.'
                ], 403);
            }

            $request->attributes->set('active_branch_id', $branchId);
        }

        return $next($request);
    }
}
