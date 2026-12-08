<?php

namespace Tests\Feature\Admin;

use App\Jobs\CallWebhook;
use App\Jobs\SendArticleMail;
use App\Models\Role;
use App\Models\TicketArticle;
use App\Support\FailedJobs;
use Illuminate\Support\Str;
use RuntimeException;
use Illuminate\Support\Facades\File;

class JobLogPageTest extends AdminTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = storage_path('framework/testing/job-log-page');
        File::deleteDirectory($this->dir);
        File::ensureDirectoryExists($this->dir);
        config(['logging.channels.jobs.path' => $this->dir.'/jobs.log']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function writeDay(string $date, string $lines): void
    {
        file_put_contents("{$this->dir}/jobs-{$date}.log", $lines);
    }

    public function test_admins_read_and_filter_the_log_newest_first(): void
    {
        $today = now()->format('Y-m-d');
        $this->writeDay('2026-01-02', "[2026-01-02 08:00:00] production.INFO: Old day. \n");
        $this->writeDay($today, implode("\n", [
            "[{$today} 00:00:01] production.INFO: Mail sent. {\"ticket\":\"20261027-0001\",\"to\":\"anna@customer.example\"} ",
            "[{$today} 00:00:02] production.ERROR: Job failed. {\"job\":\"CallWebhook\",\"error\":\"HTTP 500\"} ",
            '#0 stack trace line',
            "[{$today} 00:00:03] production.WARNING: Webhook refused. {\"url\":\"https://hooks.example.com\",\"list\":[\"a\",\"b\"]} ",
        ])."\n");

        $this->asAdmin()->get(route('admin.job-log.index'))->assertOk()
            ->assertSeeInOrder(['Webhook refused.', 'Job failed.', 'Mail sent.'])
            ->assertSee('anna@customer.example')
            ->assertSee('#0 stack trace line')
            ->assertSee('["a","b"]')
            ->assertSee('2026-01-02')
            ->assertDontSee('Old day.');

        $this->asAdmin()->get(route('admin.job-log.index', ['level' => 'error']))
            ->assertSee('Job failed.')->assertDontSee('Mail sent.')->assertDontSee('Webhook refused.');
        $this->asAdmin()->get(route('admin.job-log.index', ['level' => 'warning']))
            ->assertSee('Job failed.')->assertSee('Webhook refused.')->assertDontSee('Mail sent.');
        $this->asAdmin()->get(route('admin.job-log.index', ['q' => 'ANNA@']))
            ->assertSee('Mail sent.')->assertDontSee('Job failed.');
        $this->asAdmin()->get(route('admin.job-log.index', ['day' => '2026-01-02']))
            ->assertSee('Old day.')->assertDontSee('Mail sent.');

        // The overview warns about the error.
        $this->asAdmin()->get(route('admin.index'))->assertSee('The jobs log has 1 error from the last 24 hours.');
    }

    public function test_a_day_can_be_downloaded(): void
    {
        $this->writeDay('2026-01-02', "[2026-01-02 08:00:00] production.INFO: Old day. \n");

        $response = $this->asAdmin()->get(route('admin.job-log.download', '2026-01-02'))->assertOk();
        $this->assertStringContainsString('jobs-2026-01-02.log', (string) $response->headers->get('Content-Disposition'));
        $this->asAdmin()->get(route('admin.job-log.download', '2026-01-03'))->assertNotFound();
        $this->asAdmin()->get(route('admin.job-log.download', '..%2F..%2F.env'))->assertNotFound();
    }

    public function test_an_empty_log_explains_itself(): void
    {
        $this->asAdmin()->get(route('admin.job-log.index'))->assertOk()->assertSee(__('admin.job_log.none'));
    }

    public function test_the_page_needs_the_log_permission(): void
    {
        $role = Role::create(['name' => 'Backups only', 'kind' => 'staff', 'permissions' => ['backup:write']]);
        $this->operator->forceFill(['role_id' => $role->id])->save();

        $this->actingAs($this->operator)->get(route('admin.job-log.index'))->assertForbidden();

        $role->update(['permissions' => ['backup:write', 'log:read']]);
        $this->actingAs($this->operator->fresh())->get(route('admin.job-log.index'))->assertOk();
    }

    private function failJob(object $job, string $error): void
    {
        app('queue.failer')->log('database', 'default', json_encode([
            'uuid' => (string) Str::uuid(),
            'displayName' => get_class($job),
            'data' => ['commandName' => get_class($job), 'command' => serialize($job)],
        ]), new RuntimeException($error));
    }

    private function answer(string $status): TicketArticle
    {
        $article = $this->ticket()->articles()->create(['type' => 'outbound', 'to' => 'carl@customer.example', 'subject' => 'Re', 'body_text' => 'Hi', 'message_id' => uniqid('out-').'@helpdesk.example']);
        $article->forceFill(['send_status' => $status])->save();

        return $article;
    }

    public function test_failed_jobs_are_listed_and_can_be_removed(): void
    {
        $failedAnswer = $this->answer('failed');
        $sentLater = $this->answer('sent');
        $this->failJob(new SendArticleMail($failedAnswer), 'Connection could not be established with host "ssl://mail.example.com:587"');
        $this->failJob(new SendArticleMail($sentLater), 'Old failure, sent later');
        $this->failJob(new CallWebhook('https://hooks.example.com/T0K3N', 'very-secret', 'ticket_created', []), 'HTTP 503');

        $this->asAdmin()->get(route('admin.job-log.index'))->assertOk()
            ->assertSee('Failed jobs (2)')
            ->assertSee(route('tickets.show', $failedAnswer->ticket), false)
            ->assertSee($failedAnswer->ticket->number)
            ->assertSee('carl@customer.example')
            ->assertSee('Connection could not be established with host &quot;ssl://mail.example.com:587&quot;', false)
            ->assertDontSee('JobLogPageTest.php')
            ->assertSee('ticket_created')
            ->assertSee('https://hooks.example.com')
            ->assertDontSee('T0K3N')
            ->assertDontSee('very-secret')
            ->assertDontSee('Old failure, sent later');

        // The overview counts only what needs attention.
        $this->asAdmin()->get(route('admin.index'))->assertSee('2 background jobs failed.');

        $id = app(FailedJobs::class)->open()->firstWhere('job', 'CallWebhook')['id'];
        $this->asAdmin()->delete(route('admin.job-log.failed.forget', $id))->assertRedirect();
        $this->asAdmin()->get(route('admin.index'))->assertSee('1 background job failed.');
        $this->asAdmin()->delete(route('admin.job-log.failed.forget', $id))->assertNotFound();

        // The daily clean-up drops the failure of the answer that was sent later.
        $this->assertSame(1, app(FailedJobs::class)->pruneResolved());

        $this->asAdmin()->delete(route('admin.job-log.failed.flush'))->assertRedirect();
        $this->assertSame(0, count(app('queue.failer')->all()));
        $this->asAdmin()->get(route('admin.index'))->assertDontSee('failed. See Administration');
    }

    public function test_sending_an_answer_clears_its_earlier_failures(): void
    {
        $answer = $this->answer('failed');
        $other = $this->answer('failed');
        $this->failJob(new SendArticleMail($answer), 'SMTP down');
        $this->failJob(new SendArticleMail($other), 'SMTP down');

        SendArticleMail::dispatchSync($answer->fresh());

        $this->assertSame('sent', $answer->fresh()->send_status);
        $this->assertSame([$other->ticket->number], app(FailedJobs::class)->open()->map(fn ($job) => $job['ticket']->number)->all());
    }
}
