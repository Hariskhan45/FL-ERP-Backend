<?php

namespace App\Http\Controllers\API\HRM;

use App\Http\Controllers\Controller;
use App\Models\HRM\AttendancePolicy;
use App\Models\HRM\EmployeePolicyAssignment;
use App\Models\HRM\Employee;
use Illuminate\Http\Request;

class HRMDashboard extends Controller
{
    /**
     * Get HRM dashboard statistics
     */
    public function getStatistics()
    {
        try {
            $totalPolicies = AttendancePolicy::count();
            $activePolicies = AttendancePolicy::where('is_active', true)->count();
            $totalAssignments = EmployeePolicyAssignment::count();
            $activeAssignments = EmployeePolicyAssignment::where('status', 'active')
                ->where(function ($q) {
                    $q->whereNull('end_date')
                        ->orWhere('end_date', '>=', now()->toDateString());
                })
                ->where('start_date', '<=', now()->toDateString())
                ->count();
            
            // Calculate average working hours (assuming 8 hours default if no policies)
            $avgWorkingHours = AttendancePolicy::where('is_active', true)
                ->avg('working_hours_per_day') ?? 0;

            return response()->json([
                'success' => true,
                'data' => [
                    'total_policies' => $totalPolicies,
                    'active_policies' => $activePolicies,
                    'total_assignments' => $totalAssignments,
                    'active_assignments' => $activeAssignments,
                    'avg_working_hours' => round($avgWorkingHours, 1),
                ],
                'message' => 'HRM statistics fetched successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch HRM statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
