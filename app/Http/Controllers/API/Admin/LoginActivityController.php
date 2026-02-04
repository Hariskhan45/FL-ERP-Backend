<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseAPIController;
use App\Models\Admin\LoginActivity;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class LoginActivityController extends BaseAPIController
{
    /**
     * Display a paginated listing of login activities.
     */
    public function index(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $query = LoginActivity::query()
                    ->with('user');

                // Search by user name or email
                if ($request->search) {
                    $query->whereHas('user', function ($q) use ($request) {
                        $q->where('name', 'like', '%' . $request->search . '%')
                            ->orWhere('email', 'like', '%' . $request->search . '%');
                    });
                }

                // Filter by user
                if ($request->user_id) {
                    $query->where('user_id', $request->user_id);
                }

                // Filter by status (active sessions vs logged out)
                if ($request->has('status')) {
                    if ($request->status === 'active') {
                        $query->whereNull('logout_at');
                    } elseif ($request->status === 'logged_out') {
                        $query->whereNotNull('logout_at');
                    }
                }

                // Filter by date range
                if ($request->date_from) {
                    $query->where('login_at', '>=', $request->date_from);
                }
                if ($request->date_to) {
                    $query->where('login_at', '<=', $request->date_to . ' 23:59:59');
                }

                // Sorting
                $sortField = $request->sortField ?? 'login_at';
                $sortOrder = $request->sortOrder === 'asc' ? 'asc' : 'desc';
                $query->orderBy($sortField, $sortOrder);

                // Pagination
                $limit = $request->limit ?? 10;
                $page = $request->page ?? 1;
                $total = $query->count();

                $activities = $query->offset(($page - 1) * $limit)
                    ->limit($limit)
                    ->get();

                return [
                    'data' => $activities,
                    'total' => $total,
                    'page' => (int) $page,
                    'limit' => (int) $limit,
                ];
            },
            'Login activities retrieved successfully',
            'Failed to retrieve login activities'
        );
    }

    /**
     * Force logout an active session.
     */
    public function forceLogout(LoginActivity $loginActivity)
    {
        return $this->doDBTransaction(
            function () use ($loginActivity) {
                if ($loginActivity->isLoggedOut()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Session is already logged out.',
                    ], 422);
                }

                $loginActivity->logoutWithReasonAndIpAddress(
                    'Force logout by admin: ' . auth()->user()->name,
                    request()->ip()
                );

                // Revoke the Sanctum token to invalidate the session
                if ($loginActivity->token) {
                    PersonalAccessToken::where('id', $loginActivity->token)->delete();
                }

                return $loginActivity->fresh(['user']);
            },
            'Session terminated successfully',
            'Failed to terminate session'
        );
    }

    /**
     * Bulk force logout multiple active sessions.
     */
    public function bulkForceLogout(Request $request)
    {
        return $this->doDBTransaction(
            function () use ($request) {
                $validated = $request->validate([
                    'ids' => 'required|array',
                    'ids.*' => 'integer|exists:login_activities,id',
                ]);

                $count = 0;
                $adminName = auth()->user()->name;

                foreach ($validated['ids'] as $id) {
                    $activity = LoginActivity::find($id);
                    if ($activity && !$activity->isLoggedOut()) {
                        $activity->logoutWithReasonAndIpAddress(
                            'Bulk force logout by admin: ' . $adminName,
                            request()->ip()
                        );

                        if ($activity->token) {
                            PersonalAccessToken::where('id', $activity->token)->delete();
                        }

                        $count++;
                    }
                }

                return ['terminated_count' => $count];
            },
            'Sessions terminated successfully',
            'Failed to terminate sessions'
        );
    }
}
