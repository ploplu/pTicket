<?php

namespace Tests\Feature\Mail;

use App\Events\TicketCreated;
use App\Jobs\CallWebhook;
use App\Jobs\FetchMail;
use App\Mail\RuleMail;
use App\Models\EventRule;
use App\Models\Group;
use App\Models\MailAccount;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\NewTicketAlert;
use App\Support\UrlGuard;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class EventsTest extends InboundTestCase
{
    private function eventRule(string $trigger, array $conditions, string $type, array $config): EventRule
    {
        $rule = EventRule::create(['name' => 'r', 'trigger' => $trigger, 'conditions' => $conditions]);
        $rule->actions()->create(['type' => $type, 'config' => $config]);

        return $rule;
    }

    public function test_ticket_created_is_not_fired_for_replies_or_trash(): void
    {
        Event::fake([TicketCreated::class]);

        $this->receive('new-ticket.eml');
        $this->receive('reply-header.eml');
        $this->receive('spam.eml');

        Event::assertDispatchedTimes(TicketCreated::class, 1);
    }

    public function test_new_ticket_alert_goes_to_alerted_group_members(): void
    {
        Notification::fake();

        $support = Group::where('name', 'Support')->first(); // mapped to General with alerts on (seeder)
        $member = User::factory()->operator()->create();
        $inactive = User::factory()->operator()->create(['is_active' => false]);
        $outsider = User::factory()->operator()->create();
        $support->users()->attach([$member->id, $inactive->id]);

        $this->receive('new-ticket.eml');

        Notification::assertSentTo($member, NewTicketAlert::class);
        Notification::assertNotSentTo([$inactive, $outsider], NewTicketAlert::class);
    }

    public function test_no_alerts_when_queue_alerts_are_off(): void
    {
        Notification::fake();
        $this->general->update(['alert_on_new' => false]);
        Group::where('name', 'Support')->first()->users()->attach(User::factory()->operator()->create());

        $this->receive('new-ticket.eml');

        Notification::assertNothingSent();
    }

    public function test_send_mail_action_with_placeholders(): void
    {
        Mail::fake();
        $this->eventRule('ticket_created', [['field' => 'from', 'operator' => 'matches', 'value' => '*@customer.example']], 'send_mail', [
            'to' => '{{customer.email}}, manager@helpdesk.example',
            'subject' => 'Received {{ticket.number}}',
            'body' => 'Hi {{customer.name}}, we got "{{ticket.subject}}".',
        ]);

        $this->receive('new-ticket.eml');
        $ticket = Ticket::first();

        Mail::assertQueued(RuleMail::class, function (RuleMail $mail) use ($ticket) {
            return $mail->hasTo('alice@customer.example')
                && $mail->hasTo('manager@helpdesk.example')
                && $mail->mailSubject === "Received {$ticket->number}"
                && $mail->body === 'Hi Alice Müller, we got "Printer broken".';
        });
    }

    public function test_rule_mails_carry_the_queue_headers(): void
    {
        Mail::fake();
        Queue::query()->update(['mail_headers' => json_encode([['name' => 'X-Department', 'value' => 'Desk {{ticket.number}}']])]);
        $this->eventRule('ticket_created', [], 'send_mail', ['to' => 'manager@helpdesk.example', 'subject' => 'New', 'body' => 'x']);

        $this->receive('new-ticket.eml');
        $ticket = Ticket::first();

        Mail::assertQueued(RuleMail::class, fn (RuleMail $mail) => $mail->extraHeaders === ['X-Department' => "Desk {$ticket->number}"]
            && $mail->headers()->text['Auto-Submitted'] === 'auto-generated');
    }

    public function test_send_mail_is_suppressed_for_auto_replies(): void
    {
        Mail::fake();
        $this->eventRule('mail_received', [], 'send_mail', ['to' => '{{customer.email}}', 'subject' => 'x', 'body' => 'y']);

        $this->receive('autoreply.eml');

        Mail::assertNothingQueued();
    }

    public function test_conditions_must_all_match(): void
    {
        Mail::fake();
        $this->eventRule('ticket_created', [
            ['field' => 'subject', 'operator' => 'contains', 'value' => 'printer'],
            ['field' => 'queue_id', 'operator' => 'equals', 'value' => '999'],
        ], 'send_mail', ['to' => 'x@helpdesk.example', 'subject' => 'x', 'body' => 'y']);

        $this->receive('new-ticket.eml');

        Mail::assertNothingQueued();
    }

    public function test_set_queue_and_priority_actions(): void
    {
        $sales = Queue::create(['name' => 'Sales']);
        $rule = $this->eventRule('ticket_created', [['field' => 'subject', 'operator' => 'contains', 'value' => 'quote']], 'set_queue', ['queue_id' => $sales->id]);
        $rule->actions()->create(['type' => 'set_priority', 'config' => ['priority' => 1], 'position' => 2]);

        $this->receive('sales.eml');

        $ticket = Ticket::first();
        $this->assertSame($sales->id, $ticket->queue_id);
        $this->assertSame(1, $ticket->priority);
    }

    public function test_webhook_is_dispatched_with_payload(): void
    {
        Bus::fake([CallWebhook::class]);
        $this->eventRule('mail_received', [], 'webhook', ['url' => 'https://hooks.example.com/in', 'secret' => 's3cret']);

        $this->receive('new-ticket.eml');

        Bus::assertDispatched(CallWebhook::class, fn (CallWebhook $job) => $job->url === 'https://hooks.example.com/in'
            && $job->event === 'mail_received'
            && $job->payload['ticket']['subject'] === 'Printer broken'
            && $job->payload['ticket']['customer']['email'] === 'alice@customer.example');
    }

    public function test_webhook_with_own_content_fills_in_placeholders(): void
    {
        Bus::fake([CallWebhook::class]);
        $this->eventRule('mail_received', [], 'webhook', ['url' => 'https://chat.example.com/hook', 'format' => 'custom', 'content_type' => 'json',
            'body' => '{"text": "{{event}}: {{ticket.subject}} from {{customer.email}}", "quoted": "{{article.text}}"}']);
        $this->eventRule('mail_received', [], 'webhook', ['url' => 'https://chat.example.com/text', 'format' => 'custom', 'content_type' => 'text',
            'body' => 'Ticket {{ticket.subject}}']);

        $this->receive('new-ticket.eml');

        Bus::assertDispatched(CallWebhook::class, function (CallWebhook $job) {
            if ($job->url !== 'https://chat.example.com/hook') {
                return false;
            }
            $data = json_decode($job->body, true);

            // Values with quotes, line breaks or backslashes are escaped and stay valid JSON.
            return $job->contentType === 'application/json'
                && $data['text'] === 'mail_received: Printer broken from alice@customer.example'
                && is_string($data['quoted']) && $data['quoted'] !== '';
        });
        Bus::assertDispatched(CallWebhook::class, fn (CallWebhook $job) => $job->url === 'https://chat.example.com/text'
            && $job->body === 'Ticket Printer broken' && str_starts_with($job->contentType, 'text/plain'));
    }

    public function test_webhook_sends_own_content_and_refuses_broken_json(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->app->instance(UrlGuard::class, new class extends UrlGuard
        {
            protected function lookup(string $host): array
            {
                return ['93.184.216.34'];
            }
        });

        (new CallWebhook('https://hooks.example.com/in', 's3cret', 'x', [], '{"text":"hi"}'))->handle(app(UrlGuard::class));
        Http::assertSent(fn ($request) => $request->body() === '{"text":"hi"}'
            && str_starts_with($request->header('Content-Type')[0], 'application/json')
            && $request->header('X-Ticket-Signature')[0] === 'sha256='.hash_hmac('sha256', '{"text":"hi"}', 's3cret'));

        // A placeholder outside quotes that turned into text: not sent, the job fails.
        $job = new CallWebhook('https://hooks.example.com/in', null, 'x', [], '{"priority": Printer broken}');
        $job->withFakeQueueInteractions()->handle(app(UrlGuard::class));
        $job->assertFailed();
        Http::assertSentCount(1);
    }

    public function test_webhook_request_is_signed(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->app->instance(UrlGuard::class, new class extends UrlGuard
        {
            protected function lookup(string $host): array
            {
                return ['93.184.216.34'];
            }
        });

        $payload = ['event' => 'x', 'ticket' => ['id' => 1]];
        (new CallWebhook('https://hooks.example.com/in', 's3cret', 'x', $payload))->handle(app(UrlGuard::class));

        Http::assertSent(function ($request) {
            return $request->url() === 'https://hooks.example.com/in'
                && $request->header('X-Ticket-Signature')[0] === 'sha256='.hash_hmac('sha256', $request->body(), 's3cret')
                && $request->header('X-Ticket-Event')[0] === 'x';
        });
    }

    public function test_url_guard_blocks_internal_targets(): void
    {
        $guard = new UrlGuard;

        foreach (['http://127.0.0.1/x', 'http://10.1.2.3/', 'http://[::1]/', 'http://169.254.169.254/latest', 'ftp://example.com/', 'https://user:pw@example.com/'] as $url) {
            try {
                $guard->resolve($url);
                $this->fail("{$url} should be refused");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame('10.1.2.3', $guard->resolve('http://10.1.2.3/', allowPrivate: true)['ip']);
    }

    public function test_fetch_command_queues_due_active_accounts_only(): void
    {
        Bus::fake([FetchMail::class]);
        $this->account->update(['fetch_schedule' => '* * * * *']);
        MailAccount::create(['name' => 'Off', 'email' => 'off@helpdesk.example', 'active' => false, 'fetch_schedule' => '* * * * *']);
        MailAccount::create(['name' => 'Hourly', 'email' => 'hourly@helpdesk.example', 'active' => true, 'fetch_schedule' => '0 0 1 1 *']);

        $this->artisan('ticket:fetch-mail')->assertSuccessful();

        Bus::assertDispatchedTimes(FetchMail::class, 1);
        Bus::assertDispatched(FetchMail::class, fn ($job) => $job->account->is($this->account));
    }

    public function test_import_eml_command(): void
    {
        $this->artisan('ticket:import-eml', [
            'account' => $this->account->id,
            'files' => [base_path('tests/Fixtures/mail/new-ticket.eml'), base_path('tests/Fixtures/mail/spam.eml')],
        ])->assertSuccessful();

        $this->assertSame(2, Ticket::count());
    }
}
