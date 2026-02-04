<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance as Middleware;
use Illuminate\Support\Facades\DB;
use Closure;
use Illuminate\Support\Facades\Auth;

class PreventRequestsDuringMaintenance extends Middleware
{
    /**
     * The URIs that should be reachable while maintenance mode is enabled.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Add specific routes that should bypass maintenance mode, if any
    ];

    /**
     * Handle an incoming request.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        // Fetch the is_maintenance_mode value from the Settings table
        $isMaintenanceMode = DB::table('settings')->where('key', 'is_maintenance_mode')->value('value');

        // If maintenance mode is active, prevent requests and revoke the token
        if ($isMaintenanceMode) {
            // Check if user is authenticated
            if (Auth::check()) {
                // Revoke user's token (for example, if you use Passport or Sanctum)
                $user = Auth::user();
                $user->tokens()->delete(); // Remove all tokens of the user (assuming you're using Laravel Sanctum or Passport)

                // You can also add any additional logic for user session handling here
            }

            // Return a maintenance mode response
            return response()->json([
                'message' => 'The application is under maintenance. Please try again later.'
            ], 503);
        }

        // If not in maintenance mode, continue processing the request
        return $next($request);
    }
}
