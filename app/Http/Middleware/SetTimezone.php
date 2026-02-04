<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class SetTimezone
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Auth::check() && Auth::user()->registeredBranch) {
            date_default_timezone_set(Auth::user()->registeredBranch->timezone);
        } else {
            // Set a default timezone if no user is logged in or the user has no timezone set
            date_default_timezone_set(config('app.timezone'));
        }

        return $next($request);
    }
}
