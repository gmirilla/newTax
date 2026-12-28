<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ─── Scheduled Tasks ─────────────────────────────────────────────────────────

Schedule::command('tax:send-reminders')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->description('Send Nigerian tax compliance reminders (VAT, CIT deadlines)');

Schedule::command('tax:generate-vat-returns')
    ->monthlyOn(1, '01:00')   // 1st of each month, generate previous month's VAT return
    ->withoutOverlapping()
    ->description('Auto-generate VAT returns for all registered tenants');

// Catches online payments whose webhook never arrived
Schedule::command('payments:reconcile')->everyTenMinutes()->withoutOverlapping();

Schedule::command('invoices:mark-overdue')
    ->dailyAt('00:05')
    ->withoutOverlapping()
    ->description('Mark past-due invoices as overdue');

Schedule::command('subscriptions:downgrade-expired-trials')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->description('Downgrade expired trial tenants to the Free plan');

Schedule::command('referrals:release-stale-credit')
    ->dailyAt('00:30')
    ->withoutOverlapping()
    ->description('Refund referral credit reserved at checkout but never paid for');

Schedule::command('directory:refresh-ranking')
    ->dailyAt('00:40')
    ->withoutOverlapping()
    ->description('Regroup Shop Directory listings by completeness and activity');

Schedule::command('directory:ask-for-reviews')
    ->dailyAt('10:00')
    ->withoutOverlapping()
    ->description('Ask customers of completed orders for a review, for shops that switched reviews on');

Schedule::command('maintenance:generate-pm-work-orders')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->description('Generate PM work orders for due schedules');

// Drain the queue from the scheduler itself so a single `schedule:run` cron line is
// enough on shared hosting (no separate queue:work cron entry to go missing).
// --max-time keeps each run under a minute; runInBackground stops it delaying other
// scheduled tasks; the short overlap expiry avoids a stuck mutex if a run is killed.
// Place before the heartbeat so it is picked up by the same run's worker.
Schedule::command('queue:work --stop-when-empty --tries=3 --backoff=120 --max-time=50')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground()
    ->description('Process queued jobs (emails, notifications, FIRS) without a separate worker daemon');

Schedule::job(new \App\Jobs\QueueHeartbeatJob)
    ->everyMinute()
    ->description('Heartbeat: confirms the queue worker is alive and processing jobs');

Schedule::command('queue:check-worker-health')
    ->everyFiveMinutes()
    ->description('Alert by email if the queue worker appears down (or has recovered)');

Schedule::call(fn () => \App\Models\ErrorEvent::where('bucket_at', '<', now()->subDays(config('metrics.error_retention_days')))->delete())
    ->dailyAt('00:45')
    ->name('metrics:prune-errors')
    ->description('Delete old server error counts');

// ─── Backups ──────────────────────────────────────────────────────────────────
// Staggered: run → clean → monitor, 30 minutes apart to avoid overlap.
// backup:run shells out to the database's dump tool, which must be on the server PATH:
// mysqldump or mariadb-dump in production, pg_dump on a local PostgreSQL setup.

Schedule::command('backup:run --only-db')
    ->dailyAt('02:00')
    ->withoutOverlapping()
    ->description('Daily database backup to local disk and Namecheap SFTP');

Schedule::command('backup:clean')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->description('Prune old backups according to retention policy');

Schedule::command('backup:monitor')
    ->dailyAt('03:00')
    ->withoutOverlapping()
    ->description('Check backup health and alert on failure');
