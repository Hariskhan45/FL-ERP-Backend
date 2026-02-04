<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('api')
                ->prefix('api/finance')
                ->group(base_path('routes/api/finance.php'));

            Route::middleware('api')
                ->prefix('api/helpdesk')
                ->group(base_path('routes/api/helpdesk.php'));

            Route::middleware('api')
                ->prefix('api/hrm')
                ->group(base_path('routes/api/hrm.php'));

            Route::middleware('api')
                ->prefix('api/inventory')
                ->group(base_path('routes/api/inventory.php'));

            Route::middleware('api')
                ->prefix('api/project')
                ->group(base_path('routes/api/project.php'));

            Route::middleware('api')
                ->prefix('api/purchase')
                ->group(base_path('routes/api/purchase.php'));

            Route::middleware('api')
                ->prefix('api/reports')
                ->group(base_path('routes/api/report.php'));

            Route::middleware('api')
                ->prefix('api/sale')
                ->group(base_path('routes/api/sale.php'));

            Route::middleware('api')
                ->prefix('api/manufacturing')
                ->group(base_path('routes/api/manufacturing.php'));

            Route::middleware('api')
                ->prefix('api/formulas')
                ->group(base_path('routes/api/formulation.php'));

            Route::middleware('api')
                ->prefix('api/admin')
                ->group(base_path('routes/api/admin.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
