<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->call(function () {
            \Laravel\Sanctum\PersonalAccessToken::query()->where('last_used_at', '<', now()->subDays(30))
                ->orWhereNull('last_used_at') // Optionally delete tokens that were never used
                ->delete();
        })->everyFifteenMinutes();

//        $schedule->command('auth:clear-resets')->everyFifteenMinutes();

        // Generate daily rosters from recurring templates at 00:05
        $schedule->command('rosters:generate-daily')->dailyAt('00:05');

    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
