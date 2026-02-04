<?php

namespace App\Http\Middleware;

use App\Models\Workspace\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SubdomainMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $companySlug = $request->route('companySlug');
        $company = Company::query()->where('sub_domain', $companySlug)->first();

        if (!$company) {
            abort(404); // Or redirect to a specific page
        }

        // Attach the company to the request
        $request->attributes->set('company', $company);

        return $next($request);
    }
}
