<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CronCommandTest extends TestCase
{
    public function test_due_tasks_run_in_this_process(): void
    {
        $schedule = app(Schedule::class);
        $ran = [];

        // Replace the real schedule with test tasks.
        (fn () => $this->events = [])->call($schedule);
        $schedule->call(function () use (&$ran) {
            $ran[] = 'callback';
        })->everyMinute()->name('test-callback');
        Artisan::command('test:cron-task {--max-time=50}', function () use (&$ran) {
            $ran[] = 'command '.$this->option('max-time');
        });
        $schedule->command('test:cron-task --max-time=50')->everyMinute()->runInBackground();
        $busy = $schedule->command('test:cron-task --max-time=1')->everyMinute()->withoutOverlapping();

        // The previous run of this one still holds its lock.
        $busy->mutex->create($busy);

        $this->artisan('ticket:cron', ['--max-seconds' => 30])
            ->expectsOutputToContain('3 task(s) due, 2 ran, 1 skipped, 0 failed')
            ->assertSuccessful();

        // The command ran here, not in the background, and the overlapping one was skipped.
        $this->assertSame(['callback', 'command 50'], $ran);
    }

    public function test_the_queue_worker_is_shortened_to_the_time_left(): void
    {
        $schedule = app(Schedule::class);
        $seen = null;

        (fn () => $this->events = [])->call($schedule);
        Artisan::command('queue:work {--stop-when-empty} {--max-time=60}', function () use (&$seen) {
            $seen = $this->option('max-time');
        });
        $schedule->command('queue:work --stop-when-empty --max-time=50')->everyMinute();

        $this->artisan('ticket:cron', ['--max-seconds' => 20])->assertSuccessful();

        $this->assertContains($seen, ['14', '15']); // 20 seconds left minus 5 to finish cleanly.
    }

    public function test_a_failing_task_is_reported(): void
    {
        $schedule = app(Schedule::class);

        (fn () => $this->events = [])->call($schedule);
        Artisan::command('test:cron-fails', fn () => 3);
        $schedule->command('test:cron-fails')->everyMinute();

        $this->artisan('ticket:cron')
            ->expectsOutputToContain('1 task(s) due, 0 ran, 0 skipped, 1 failed')
            ->assertFailed();
    }
}
