<?php

namespace App\Http\Middleware;

use App\Models\Admin\LoginActivity;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Auth;

class VerifyUserIp
{
    public function handle($request, Closure $next)
    {
        $user = Auth::user();
        $ipAddress = $request->ip();
        $requestTime = Carbon::parse($request->header('X-Request-Time'));
        $userTimezone = $request->header('X-User-Timezone', config('app.timezone')); // Default to app timezone if not provided
        $currentDay = $requestTime->format('l'); // Get the current day of the week (e.g., 'Monday')
        $currentTime = $requestTime->format('H:i'); // Get the current time in 24-hour format (e.g., '14:30')

        if ($user) {
            // Fetch all active login rules for the user
            $loginRules = $user->loginRules()->where('is_active', true)->get();

            // Check if any of the rules match the conditions
            $isAuthorized = $loginRules->contains(function ($rule) use ($ipAddress, $currentDay, $currentTime) {
//                dd($rule);
                $allowedDays = $rule->week_days ? explode(',', $rule->week_days) : [];
                $ipCheck = ($rule->ip_address === '*' || $rule->ip_address == $ipAddress);
                $dayCheck = empty($allowedDays) || in_array($currentDay, $allowedDays);
                $timeCheck = ($rule->start_time === null && $rule->end_time === null) || ($currentTime >= $rule->start_time && $currentTime <= $rule->end_time);

                // Logic to allow access based on different combinations
                if ($ipCheck) {
//                    dd($allowedDays,$dayCheck, $currentDay, $timeCheck, $currentTime);
                    if (empty($allowedDays) && $rule->start_time === null && $rule->end_time === null) {
                        return true; // IP is *, and both days and time are null
                    }

                    if ($dayCheck && $rule->start_time === null && $rule->end_time === null) {
                        return true; // IP is *, and only days are provided
                    }

                    if ($rule->ip_address !== '*' && empty($allowedDays) && $rule->start_time === null && $rule->end_time === null) {
                        return true; // Specific IP, and both days and time are null
                    }

                    if ($dayCheck && $timeCheck) {
                        return true; // Check all conditions if provided
                    }
                }

                return false;
            });

            if ($isAuthorized) {
                return $next($request);
            }
        }

        // Log out the user and log the activity with reason
        $token = $request->bearerToken();
        $loginDetail = LoginActivity::query()
            ->where('token', $token)
            ->whereNull('logout_at')
            ->latest()
            ->first();


//        if ($user->roles->contains('name', 'Super Admin')) {
//            return $next($request);
//        } else {
            if ($loginDetail) {
                $loginDetail->logoutWithReasonAndIpAddress('Unauthorized access', $ipAddress);
            }
            return response()->json(['message' => 'Unauthorized access or access restricted'], 403);
//        }
//        return $next($request);
    }
}
