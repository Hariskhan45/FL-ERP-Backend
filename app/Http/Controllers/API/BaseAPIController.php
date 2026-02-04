<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Traits\AccountTransactionTrait;
use App\Traits\ActivityTrait;
use App\Traits\DBTransactionTrait;
use App\Traits\ResponseTrait;

class BaseAPIController extends Controller
{
    use ResponseTrait, ActivityTrait, DBTransactionTrait, AccountTransactionTrait;

    /**
     * Apply branch filtering to a query builder.
     *
     * Use this for models that don't have HasBranchScope (e.g. User).
     * Reads the active_branch_id set by SetBranchContext middleware.
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $branchColumn The column name for branch_id (default: 'branch_id')
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function applyBranchFilter($query, string $branchColumn = 'branch_id')
    {
        if (!auth()->check()) {
            return $query;
        }

        $user = auth()->user();
        $userRoles = $user->roles->pluck('name');

        if ($userRoles->contains('Super Admin')) {
            return $query;
        }

        $activeBranchId = request()->attributes->get('active_branch_id');

        if ($activeBranchId === 0) {
            // "All Branches" - no branch filter
            return $query;
        }

        $branchId = $activeBranchId !== null ? $activeBranchId : $user->branch_id;

        return $query->where(function ($q) use ($branchColumn, $branchId) {
            $q->where($branchColumn, $branchId)
              ->orWhere($branchColumn, 0)
              ->orWhereNull($branchColumn);
        });
    }
}
