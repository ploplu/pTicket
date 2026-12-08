<?php

use App\Portal\MagicLinks;
use App\Support\FailedJobs;
use App\Support\JobLog;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\Mfa\TrustedDevices;
use App\Tickets\WebForm;
use Illuminate\Support\Facades\Schedule;

/*
| A single OS-level job (cron on Linux, Task Scheduler on Windows) runs
| `php artisan schedule:run` every minute; everything else is scheduled here.
*/

// Process queued jobs (mail sending, webhooks) without needing a supervisor daemon.
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

// Time-based event rules: SLA due soon / breached, tickets without activity.
Schedule::command('ticket:time-events')->everyMinute()->withoutOverlapping();

// Queues a fetch for each active mail account whose own cron schedule is due.
Schedule::command('ticket:fetch-mail')->everyMinute()->withoutOverlapping();

// Daily clean-up of expired rows; what was removed goes to the jobs log.
Schedule::call(function () {
    JobLog::channel()->info('Expired rows removed.', [
        'trusted_devices' => TrustedDevices::prune(),
        'portal_links' => MagicLinks::prune(),
        'web_requests' => app(WebForm::class)->prune(),
        'failed_answers_sent_later' => app(FailedJobs::class)->pruneResolved(),
    ]);
})->daily()->name('prune-expired');

Schedule::command('auth:clear-resets')->daily();

// Nightly backup at the time set in Administration → Backups (in the display timezone).
$backupTime = '02:30';
$backupTz = 'UTC';
try {
    $backupTime = (string) app(Settings::class)->get('backup_time', '02:30');
    $backupTz = LocalTime::tz();
} catch (Throwable) {
    // Not installed yet or database unavailable: keep the default.
}
Schedule::command('ticket:backup --scheduled')
    ->dailyAt(preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $backupTime) ? $backupTime : '02:30')
    ->timezone($backupTz)
    ->withoutOverlapping(120);

// Look for a new release on GitHub; the admin overview and Administration → Updates mention it.
if (config('ticket.release.github.daily_check') && config('ticket.release.github.repo')) {
    Schedule::call(fn () => app(\App\Release\GitHubUpdates::class)->check())
        ->dailyAt('04:'.str_pad((string) (crc32((string) config('app.url')) % 60), 2, '0', STR_PAD_LEFT))
        ->name('github-update-check')
        ->withoutOverlapping();
}

if (config('ticket.geoip.license_key')) {
    Schedule::command('ticket:geoip-update')->weekly()->withoutOverlapping();
}
