<?php

use App\Support\HealthChecks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Requires one cron entry on the server: * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
// Heartbeat for System health / the /health check: proves the cron entry runs.
Schedule::call(fn () => Cache::put(HealthChecks::HEARTBEAT_KEY, now()->timestamp, 3600))->everyMinute()->name('heartbeat');
Schedule::command('cms:backup --keep=14')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('cms:reminders')->weekdays()->dailyAt('07:00')->withoutOverlapping();
Schedule::command('cms:equipment-overdue')->dailyAt('07:15')->withoutOverlapping();
Schedule::command('cms:accounting-sync')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('cms:budget-alerts')->twiceDaily(7, 13)->withoutOverlapping();
Schedule::command('cms:verify-audit')->dailyAt('02:30'); // a failure shows in the scheduler log; see docs/DEPLOYMENT.md
Schedule::command('cms:reconcile --alert')->dailyAt('02:45');
