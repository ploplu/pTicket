<?php

namespace Tests\Feature\Tickets;

use App\Jobs\CallWebhook;
use App\Jobs\SendArticleMail;
use App\Support\UrlGuard;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class JobLogTest extends TicketTestCase
{
    private string $log;

    protected function setUp(): void
    {
        parent::setUp();

        $this->log = storage_path('framework/testing/jobs-test.log');
        @unlink($this->log);
        config(['logging.channels.jobs' => ['driver' => 'single', 'path' => $this->log, 'level' => 'info']]);
        Log::forgetChannel('jobs');
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('jobs');
        @unlink($this->log);
        parent::tearDown();
    }

    private function logged(): string
    {
        return is_file($this->log) ? file_get_contents($this->log) : '';
    }

    public function test_sent_answers_are_logged_with_their_ticket(): void
    {
        $ticket = $this->ticket();
        $this->inbound($ticket);

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Please unplug it.',
        ])->assertRedirect();

        $log = $this->logged();
        $this->assertStringContainsString('testing.INFO: Mail sent.', $log);
        $this->assertStringContainsString('"ticket":"'.$ticket->number.'"', $log);
        $this->assertStringContainsString('carl@customer.example', $log);
        $this->assertMatchesRegularExpression('/testing\.INFO: Job finished\. \{"job":"SendArticleMail".*"seconds":/', $log);
    }

    public function test_failed_jobs_are_logged_with_the_reason(): void
    {
        $ticket = $this->ticket(['mail_account_id' => null]);
        $article = $ticket->articles()->create(['type' => 'outbound', 'to' => 'carl@customer.example', 'subject' => 'Re', 'body_text' => 'Hi']);

        SendArticleMail::dispatch($article);

        $log = $this->logged();
        $this->assertStringContainsString('testing.ERROR: Mail not sent.', $log);
        $this->assertMatchesRegularExpression('/testing\.ERROR: Job failed\. \{"job":"SendArticleMail".*"error":/', $log);
        $this->assertStringNotContainsString('Job finished', $log);
    }

    public function test_webhook_lines_leave_out_the_url_path(): void
    {
        Http::fake(['*' => Http::response('nope', 500)]);
        $this->app->instance(UrlGuard::class, new class extends UrlGuard
        {
            protected function lookup(string $host): array
            {
                return ['93.184.216.34'];
            }
        });

        try {
            CallWebhook::dispatch('https://hooks.example.com/T0K3N/secret?key=abc', null, 'ticket_created', ['x' => 1]);
        } catch (\Throwable) {
            // The sync queue rethrows the failure.
        }

        $log = $this->logged();
        $this->assertStringContainsString('Job failed.', $log);
        $this->assertStringNotContainsString('T0K3N', $log);
        $this->assertStringNotContainsString('key=abc', $log);
    }

    public function test_scheduled_tasks_are_logged_and_routine_runs_only_at_debug_level(): void
    {
        $events = collect(app(Schedule::class)->events());
        $backup = $events->first(fn (Event $e) => str_contains((string) $e->command, 'ticket:backup'));
        $timeEvents = $events->first(fn (Event $e) => str_contains((string) $e->command, 'ticket:time-events'));

        $backup->exitCode = 0;
        event(new ScheduledTaskFinished($backup, 3.5));
        $timeEvents->exitCode = 0;
        event(new ScheduledTaskFinished($timeEvents, 0.1));
        $backup->exitCode = 1;
        event(new ScheduledTaskFailed($backup, new RuntimeException('Disk full, see https://status.example.com/incident/42')));

        $log = $this->logged();
        $this->assertStringContainsString('testing.INFO: Task finished. {"task":"ticket:backup --scheduled","seconds":3.5}', $log);
        $this->assertStringContainsString('testing.ERROR: Task failed. {"task":"ticket:backup --scheduled","exit_code":1,"error":"Disk full, see https://status.example.com/…"}', $log);
        $this->assertStringNotContainsString('time-events', $log);
    }
}
