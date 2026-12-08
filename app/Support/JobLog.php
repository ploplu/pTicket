<?php

namespace App\Support;

use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event as ScheduledTask;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Log;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The background jobs log (storage/logs/jobs-YYYY-MM-DD.log): every queued
 * job (mail sending, webhooks, mail fetches) and every scheduled task, with
 * how long it took and why it failed. The jobs add their own detail lines.
 *
 * Successful runs of the every-minute tasks are logged at "debug" level, so
 * they only show with LOG_JOBS_LEVEL=debug; everything else is "info" or above.
 */
class JobLog
{
    /** @var array<string, float> start time per running queued job */
    private static array $started = [];

    public static function channel(): LoggerInterface
    {
        return Log::channel('jobs');
    }

    /**
     * An error message fit for the log: one line, shortened, and with the path
     * and query of URLs removed (webhook URLs often contain tokens).
     */
    public static function error(Throwable|string $error): string
    {
        $message = $error instanceof Throwable ? $error->getMessage() : $error;
        $message = preg_replace('~\b(https?://[^/\s?#]+)[^\s]*~i', '$1/…', $message);

        return mb_substr(trim(preg_replace('/\s+/', ' ', $message)), 0, 500);
    }

    /** Scheme and host of a URL, without path or query. */
    public static function host(string $url): string
    {
        $parts = parse_url($url);

        return isset($parts['host']) ? ($parts['scheme'] ?? 'https').'://'.$parts['host'] : '?';
    }

    public static function register(Dispatcher $events): void
    {
        $events->listen(JobProcessing::class, function (JobProcessing $event) {
            self::$started[self::key($event->job)] = microtime(true);
            self::channel()->debug('Job started.', self::job($event->job));
        });

        $events->listen(JobProcessed::class, function (JobProcessed $event) {
            $seconds = self::elapsed($event->job);

            if ($event->job->hasFailed()) {
                return; // Logged by JobFailed.
            }

            self::channel()->info($event->job->isReleased() ? 'Job put back on the queue.' : 'Job finished.',
                self::job($event->job) + ['seconds' => $seconds]);
        });

        $events->listen(JobExceptionOccurred::class, function (JobExceptionOccurred $event) {
            if ($event->job->hasFailed()) {
                return; // No attempts left: logged by JobFailed.
            }

            self::channel()->warning('Job attempt failed, it will be retried.', self::job($event->job) + [
                'seconds' => self::elapsed($event->job),
                'error' => self::error($event->exception),
            ]);
        });

        $events->listen(JobFailed::class, function (JobFailed $event) {
            self::channel()->error('Job failed.', self::job($event->job) + [
                'seconds' => self::elapsed($event->job),
                'error' => self::error($event->exception),
            ]);
        });

        $events->listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $event) => self::channel()->debug('Task started.', self::task($event->task)));

        $events->listen(ScheduledTaskFinished::class, function (ScheduledTaskFinished $event) {
            $task = $event->task;

            if ($task->runInBackground) {
                self::channel()->debug('Task started in the background.', self::task($task));
            } elseif ($task->exitCode === null) {
                // Event::run() returned early: the previous run still holds the overlap lock.
                self::channel()->log(self::routine($task) ? 'debug' : 'warning',
                    'Task skipped: its previous run is still busy.', self::task($task));
            } elseif ((int) $task->exitCode === 0) {
                self::channel()->log(self::routine($task) ? 'debug' : 'info', 'Task finished.',
                    self::task($task) + ['seconds' => $event->runtime]);
            }
            // A non-zero exit code is reported by ScheduledTaskFailed.
        });

        $events->listen(ScheduledBackgroundTaskFinished::class, function (ScheduledBackgroundTaskFinished $event) {
            $task = $event->task;

            if ((int) $task->exitCode === 0) {
                self::channel()->log(self::routine($task) ? 'debug' : 'info', 'Background task finished.', self::task($task));
            } else {
                self::channel()->error('Background task failed.', self::task($task) + ['exit_code' => $task->exitCode]);
            }
        });

        $events->listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $event) => self::channel()->error('Task failed.',
            self::task($event->task) + ['exit_code' => $event->task->exitCode, 'error' => self::error($event->exception)]));

        $events->listen(ScheduledTaskSkipped::class, fn (ScheduledTaskSkipped $event) => self::channel()->debug('Task skipped: its conditions were not met.', self::task($event->task)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function job(Job $job): array
    {
        return array_filter([
            'job' => class_basename($job->resolveName()),
            'id' => $job->getJobId() ?: null,
            'attempt' => $job->attempts(),
            'tries' => $job->maxTries(),
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * @return array<string, mixed>
     */
    private static function task(ScheduledTask $task): array
    {
        return ['task' => self::taskName($task)];
    }

    /** "ticket:fetch-mail", "prune-magic-links", … */
    public static function taskName(ScheduledTask $task): string
    {
        if ($task instanceof CallbackEvent || ! $task->command) {
            return $task->description ?: 'closure';
        }

        return trim(preg_replace('~^.*?artisan[\'"]?\s+~', '', $task->command)) ?: $task->command;
    }

    /** Tasks that run every minute: their successful runs are only worth a debug line. */
    private static function routine(ScheduledTask $task): bool
    {
        return $task->expression === '* * * * *';
    }

    private static function key(Job $job): string
    {
        return $job->uuid() ?? spl_object_hash($job);
    }

    private static function elapsed(Job $job): ?float
    {
        $start = self::$started[$key = self::key($job)] ?? null;
        unset(self::$started[$key]);

        return $start === null ? null : round(microtime(true) - $start, 2);
    }
}
