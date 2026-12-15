<?php

namespace DataCleanup\Retention;

use Igniter\System\Classes\BaseExtension;
use Illuminate\Console\Scheduling\Schedule;

/**
 * DataCleanup for TastyIgniter 4.
 *
 * Removes customer data from past orders and reservations on a schedule.
 * Never touches orders or reservations whose day is today or later, nor customer accounts.
 * All rules live in Cleanup.php, all settings in config.php.
 */
class Extension extends BaseExtension
{
    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(__DIR__.'/../config.php', 'datacleanup');

        $this->registerConsoleCommand('datacleanup.run', Run::class);
    }

    public function registerSchedule(Schedule $schedule): void
    {
        if (!Configuration::enabled()) {
            return;
        }

        // Daily: orders and reservations whose day is over.
        $schedule->command('datacleanup:run --only=orders,reservations')
            ->dailyAt(Configuration::runAt())
            ->timezone(Configuration::timezone())
            ->withoutOverlapping(60)
            ->name('datacleanup-daily');

        // Hourly: abandoned carts, admin notifications, expired table holds.
        $schedule->command('datacleanup:run --only=misc')
            ->hourly()
            ->withoutOverlapping(30)
            ->name('datacleanup-hourly');
    }
}
