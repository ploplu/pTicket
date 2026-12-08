<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher;
use RuntimeException;
use Throwable;

/**
 * Runs the due scheduled tasks inside this PHP process, like `schedule:run` but without
 * starting new processes. For hosts whose cron cannot run artisan, has no proc_open,
 * or can only call a web address: public/cron.php calls this command.
 */
class CronCommand extends Command
{
    protected $signature = 'ticket:cron {--max-seconds=0 : Time left for this run; queue work is shortened to fit (0 = no limit)}';

    protected $description = 'Run the due scheduled tasks in this process (used by public/cron.php)';

    public function handle(Schedule $schedule, Kernel $artisan, Dispatcher $events, ExceptionHandler $handler): int
    {
        $started = microtime(true);
        $limit = (int) $this->option('max-seconds');

        // The queue worker runs for up to 50 seconds, so it goes last.
        $due = $schedule->dueEvents($this->laravel)
            ->sortBy(fn (Event $event) => str_contains((string) $event->command, 'queue:work') ? 1 : 0)
            ->values();

        $ran = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($due as $event) {
            if (! $event->filtersPass($this->laravel)) {
                $events->dispatch(new ScheduledTaskSkipped($event));
                $skipped++;

                continue;
            }

            // Everything runs here, never as a separate process.
            $event->runInBackground = false;
            $events->dispatch(new ScheduledTaskStarting($event));
            $start = microtime(true);

            try {
                if ($event instanceof CallbackEvent) {
                    $event->run($this->laravel);
                } else {
                    $this->runTask($event, $artisan, $limit > 0 ? $limit - (microtime(true) - $started) : 0);
                }

                $events->dispatch(new ScheduledTaskFinished($event, round(microtime(true) - $start, 2)));

                if ($event->exitCode !== null && (int) $event->exitCode !== 0) {
                    throw new RuntimeException("Scheduled command [{$this->artisanCommand($event)}] failed with exit code [{$event->exitCode}].");
                }
                $ran++;
            } catch (Throwable $e) {
                $failed++;
                $events->dispatch(new ScheduledTaskFailed($event, $e));
                $handler->report($e);
            }
        }

        $this->line(sprintf('%d task(s) due, %d ran, %d skipped, %d failed, %.1f s.', $due->count(), $ran, $skipped, $failed, microtime(true) - $started));

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function runTask(Event $event, Kernel $artisan, float $secondsLeft): void
    {
        if ($event->withoutOverlapping && ! $event->mutex->create($event)) {
            $event->exitCode = null; // Logged as "previous run is still busy".

            return;
        }

        try {
            $event->callBeforeCallbacks($this->laravel);

            $command = $this->artisanCommand($event);
            if ($secondsLeft > 0 && str_starts_with($command, 'queue:work')) {
                $seconds = max(5, (int) $secondsLeft - 5);
                $command = preg_match('/--max-time=\d+/', $command)
                    ? preg_replace_callback('/--max-time=(\d+)/', fn ($m) => '--max-time='.min((int) $m[1], $seconds), $command)
                    : "{$command} --max-time={$seconds}";
            }

            $event->exitCode = $artisan->call($command);
            $event->callAfterCallbacks($this->laravel);
        } finally {
            if ($event->withoutOverlapping) {
                $event->mutex->forget($event);
            }
        }
    }

    /** "'/usr/bin/php' 'artisan' ticket:fetch-mail" → "ticket:fetch-mail" */
    private function artisanCommand(Event $event): string
    {
        return trim((string) preg_replace('~^.*?artisan[\'"]?\s+~', '', (string) $event->command));
    }
}
