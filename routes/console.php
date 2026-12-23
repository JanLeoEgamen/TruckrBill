<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the scheduler running (`php artisan schedule:work` locally, or the one-line
// cron `* * * * * php artisan schedule:run` on a server). Without it the table only
// grows; nothing breaks.
Schedule::command('notifications:prune')->dailyAt('03:00')->onOneServer();

// The audit trail keeps AUDIT_RETENTION_DAYS (365) days; the run is logged as a `system` entry.
Schedule::command('audit:prune')->dailyAt('03:20')->onOneServer();

// Failed jobs (a notification that gave up after 3 tries) are kept for a week for
// inspection (`php artisan queue:failed`), then dropped so the table does not grow.
Schedule::command('queue:prune-failed --hours=168')->dailyAt('03:10')->onOneServer();

// Step 5 of the process: the weekly billing, one bill per trucker. The day (default Wednesday) and the
// trips it takes (default Thursday to Sunday) are in System Configuration -> Billing; the day is read when
// the task comes due, so changing it needs no deploy.
Schedule::command('bills:generate')->dailyAt('06:00')
    ->when(fn () => now()->dayOfWeekIso === \App\Models\Setting::billingRunDay())
    ->onOneServer();

// The truck's trail is kept for the days set in System Configuration -> Maps (default 7), then deleted.
Schedule::command('positions:prune')->dailyAt('03:30')->onOneServer();

// Finished trips older than the days set in System Configuration -> Old trips leave the Trips list (0 = never, by hand only).
Schedule::command('trips:archive')->dailyAt('03:40')->onOneServer();

// Approved incident charges go onto an existing bill once the company's time to contest them is over.
Schedule::command('incidents:apply-charges')->hourly()->onOneServer();
