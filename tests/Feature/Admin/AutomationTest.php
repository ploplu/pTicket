<?php

namespace Tests\Feature\Admin;

use App\Enums\UserClassification;
use App\Mail\Inbound\MailboxFetcher;
use App\Mail\OAuth\OAuthTokens;
use App\Mail\Outbound\OutboundMailer;
use App\Models\ApiKey;
use App\Models\EventRule;
use App\Models\MailAccount;
use App\Models\PrefilterRule;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AutomationTest extends AdminTestCase
{
    /** @return array<string, mixed> */
    private function accountForm(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Support box', 'email' => 'Support@Helpdesk.example', 'active' => '1',
            'imap_host' => 'imap.helpdesk.example', 'imap_port' => '993', 'imap_encryption' => 'ssl', 'imap_folder' => 'INBOX',
            'smtp_host' => 'smtp.helpdesk.example', 'smtp_port' => '587', 'smtp_encryption' => 'starttls',
            'auth_type' => 'password', 'password' => 'mailbox-secret', 'fetch_schedule' => '*/5 * * * *',
            'leave_on_server' => '0', 'default_queue_id' => (string) $this->general->id,
        ];
    }

    public function test_mail_account_secrets_are_encrypted_and_write_only(): void
    {
        $this->asAdmin()->post(route('admin.mail-accounts.store'), $this->accountForm())->assertSessionHasNoErrors();
        $account = MailAccount::where('name', 'Support box')->firstOrFail();

        $this->assertSame('support@helpdesk.example', $account->email);
        $this->assertSame('mailbox-secret', $account->credential('password'));
        $this->assertStringNotContainsString('mailbox-secret', (string) DB::table('mail_accounts')->value('credentials'));
        $this->asAdmin()->get(route('admin.mail-accounts.edit', $account))->assertOk()->assertDontSee('mailbox-secret');

        // An empty password field keeps the stored one.
        $this->asAdmin()->put(route('admin.mail-accounts.update', $account), $this->accountForm(['password' => '', 'name' => 'Renamed']))->assertSessionHasNoErrors();
        $this->assertSame('mailbox-secret', $account->fresh()->credential('password'));

        // Switching to OAuth drops the password; changing the client id drops tokens.
        $account->forceFill(['credentials' => ['password' => 'mailbox-secret', 'refresh_token' => 'r1']])->save();
        $this->asAdmin()->put(route('admin.mail-accounts.update', $account), $this->accountForm([
            'auth_type' => 'oauth', 'oauth_provider' => 'microsoft', 'client_id' => 'app-1', 'client_secret' => 'cs', 'tenant' => 'contoso.onmicrosoft.com',
        ]))->assertSessionHasNoErrors();
        $creds = $account->fresh()->credentials;
        $this->assertArrayNotHasKey('password', $creds);
        $this->assertArrayNotHasKey('refresh_token', $creds);
        $this->assertSame('cs', $creds['client_secret']);
        $this->asAdmin()->get(route('admin.mail-accounts.edit', $account))->assertSee(route('mail.oauth.redirect', $account), false);
    }

    public function test_oauth_consent_hints_the_smtp_user_for_shared_mailboxes(): void
    {
        $account = MailAccount::create([
            'name' => 'Shared', 'email' => 'shared@contoso.example', 'imap_host' => 'outlook.office365.com',
            'auth_type' => 'oauth', 'oauth_provider' => 'google', 'smtp_username' => 'agent@contoso.example', // google: no discovery request
            'credentials' => ['client_id' => 'app-1', 'client_secret' => 'cs'],
        ]);

        $url = app(OAuthTokens::class)->authorizationUrl($account, 'state');
        $this->assertStringContainsString('login_hint='.urlencode('agent@contoso.example'), $url);

        // Without an SMTP username the hint stays the mailbox address.
        $account->forceFill(['smtp_username' => null])->save();
        $this->assertStringContainsString('login_hint='.urlencode('shared@contoso.example'), app(OAuthTokens::class)->authorizationUrl($account, 'state'));
    }

    public function test_mail_account_validation(): void
    {
        $this->asAdmin()->post(route('admin.mail-accounts.store'), $this->accountForm([
            'imap_host' => 'imap.example.com/evil', 'imap_encryption' => 'none', 'fetch_schedule' => 'every minute',
        ]))->assertSessionHasErrors(['imap_host', 'imap_encryption', 'fetch_schedule']);

        $this->asAdmin()->post(route('admin.mail-accounts.store'), $this->accountForm(['auth_type' => 'oauth']))
            ->assertSessionHasErrors(['oauth_provider', 'client_id']);
    }

    public function test_connection_test_reports_success_and_failure(): void
    {
        $account = MailAccount::create(['name' => 'Box', 'email' => 'box@example.com', 'imap_host' => 'imap.example.com']);

        $this->mock(MailboxFetcher::class)->shouldReceive('test')->once()->andReturn(12);
        $this->asAdmin()->post(route('admin.mail-accounts.test', $account))->assertSessionHas('status', __('admin.mail.test_ok', ['folder' => 'INBOX', 'count' => 12]));

        $this->mock(MailboxFetcher::class)->shouldReceive('test')->once()->andThrow(new RuntimeException('AUTHENTICATIONFAILED'));
        $this->asAdmin()->post(route('admin.mail-accounts.test', $account))->assertSessionHasErrors('test');
    }

    public function test_smtp_test_signs_in_or_sends_a_test_mail(): void
    {
        $account = MailAccount::create(['name' => 'Box', 'email' => 'box@example.com', 'imap_host' => 'imap.example.com', 'smtp_host' => 'smtp.example.com']);

        $this->asAdmin()->get(route('admin.mail-accounts.edit', $account))
            ->assertSee(route('admin.mail-accounts.test-smtp', $account), false)
            ->assertSee('value="'.$this->admin->email.'"', false);

        $this->mock(OutboundMailer::class)->shouldReceive('testSmtp')->once()->with(\Mockery::on(fn ($a) => $a->is($account)), null);
        $this->asAdmin()->post(route('admin.mail-accounts.test-smtp', $account), ['test_to' => ''])
            ->assertSessionHas('status', __('admin.mail.smtp_test_ok', ['host' => 'smtp.example.com']));

        $this->mock(OutboundMailer::class)->shouldReceive('testSmtp')->once()->with(\Mockery::any(), 'me@example.com');
        $this->asAdmin()->post(route('admin.mail-accounts.test-smtp', $account), ['test_to' => ' Me@Example.com '])
            ->assertSessionHas('status', __('admin.mail.smtp_test_sent', ['host' => 'smtp.example.com', 'to' => 'me@example.com', 'from' => 'box@example.com']));

        $this->mock(OutboundMailer::class)->shouldReceive('testSmtp')->once()->andThrow(new RuntimeException('535 5.7.3 Authentication unsuccessful'));
        $this->asAdmin()->post(route('admin.mail-accounts.test-smtp', $account), ['test_to' => ''])
            ->assertSessionHasErrors(['test' => __('admin.mail.smtp_test_failed', ['error' => '535 5.7.3 Authentication unsuccessful'])]);

        $this->asAdmin()->post(route('admin.mail-accounts.test-smtp', $account), ['test_to' => 'not an address'])->assertSessionHasErrors('test_to');
    }

    public function test_the_smtp_test_mail_comes_from_the_account_address(): void
    {
        $account = MailAccount::create(['name' => 'Shared box', 'email' => 'shared@example.com', 'imap_host' => 'imap.example.com', 'smtp_host' => 'smtp.example.com']);
        $sent = new \ArrayObject;
        $transport = new class($sent) extends \Symfony\Component\Mailer\Transport\AbstractTransport
        {
            public function __construct(private \ArrayObject $sent)
            {
                parent::__construct();
            }

            protected function doSend(\Symfony\Component\Mailer\SentMessage $message): void
            {
                $this->sent[] = $message->getOriginalMessage();
            }

            public function __toString(): string
            {
                return 'capture://';
            }
        };
        $mailer = $this->partialMock(OutboundMailer::class, fn ($m) => $m->shouldReceive('transport')->andReturn($transport));

        $mailer->testSmtp($account, 'me@example.com');

        $this->assertCount(1, $sent);
        $this->assertSame('shared@example.com', $sent[0]->getFrom()[0]->getAddress());
        $this->assertSame('me@example.com', $sent[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('smtp.example.com', $sent[0]->getTextBody());

        $this->expectExceptionMessage(__('admin.mail.smtp_test_no_server'));
        $mailer->testSmtp(MailAccount::create(['name' => 'No SMTP', 'email' => 'nosmtp@example.com']), null);
    }

    public function test_admins_can_fetch_one_account_by_hand(): void
    {
        $account = MailAccount::create(['name' => 'Box', 'email' => 'box@example.com', 'imap_host' => 'imap.example.com', 'active' => false]);

        $this->asAdmin()->get(route('admin.mail-accounts.index'))->assertSee(route('admin.mail-accounts.fetch', $account), false);

        $this->mock(MailboxFetcher::class)->shouldReceive('fetch')->once()->andReturn(['created' => 2, 'appended' => 1]);
        $this->asAdmin()->from(route('admin.mail-accounts.index'))->post(route('admin.mail-accounts.fetch', $account))
            ->assertRedirect(route('admin.mail-accounts.index'))
            ->assertSessionHas('status', 'Box: 2 new tickets, 1 reply added to a ticket.');

        $this->mock(MailboxFetcher::class)->shouldReceive('fetch')->once()->andReturn([]);
        $this->asAdmin()->post(route('admin.mail-accounts.fetch', $account))->assertSessionHas('status', __('admin.mail.fetched_nothing', ['name' => 'Box']));

        $this->mock(MailboxFetcher::class)->shouldReceive('fetch')->once()->andThrow(new RuntimeException('AUTHENTICATIONFAILED'));
        $this->asAdmin()->post(route('admin.mail-accounts.fetch', $account))
            ->assertSessionHas('fetch_error', __('admin.mail.fetch_failed', ['name' => 'Box', 'error' => 'AUTHENTICATIONFAILED']));

        $operator = \App\Models\User::factory()->operator()->create(['mfa_enabled' => false]);
        $this->actingAs($operator)->post(route('admin.mail-accounts.fetch', $account))->assertForbidden();
        $this->actingAs($operator)->post(route('admin.mail-accounts.fetch-all'))->assertForbidden();
    }

    public function test_fetch_all_runs_every_active_account_and_reports_each(): void
    {
        MailAccount::create(['name' => 'Alpha', 'email' => 'a@example.com', 'imap_host' => 'imap.example.com', 'active' => true]);
        MailAccount::create(['name' => 'Beta', 'email' => 'b@example.com', 'imap_host' => 'imap.example.com', 'active' => true]);
        MailAccount::create(['name' => 'Off', 'email' => 'o@example.com', 'imap_host' => 'imap.example.com', 'active' => false]);

        $fetcher = $this->mock(MailboxFetcher::class);
        $fetcher->shouldReceive('fetch')->with(\Mockery::on(fn ($a) => $a->name === 'Alpha'))->once()->andReturn(['created' => 1]);
        $fetcher->shouldReceive('fetch')->with(\Mockery::on(fn ($a) => $a->name === 'Beta'))->once()->andThrow(new RuntimeException('timeout'));

        $this->asAdmin()->post(route('admin.mail-accounts.fetch-all'))
            ->assertSessionHas('status', 'Alpha: 1 new ticket.')
            ->assertSessionHas('fetch_error', __('admin.mail.fetch_failed', ['name' => 'Beta', 'error' => 'timeout']));
    }

    public function test_a_running_fetch_blocks_a_second_one_on_the_same_account(): void
    {
        $account = MailAccount::create(['name' => 'Box', 'email' => 'box@example.com', 'imap_host' => 'imap.invalid', 'active' => true]);
        $lock = \Illuminate\Support\Facades\Cache::lock('mail-fetch:'.$account->id, 60);
        $lock->get();

        try {
            // Refused before any connection attempt.
            $this->asAdmin()->post(route('admin.mail-accounts.fetch', $account))
                ->assertSessionHas('fetch_error', __('admin.mail.fetch_busy', ['name' => 'Box']));

            // The scheduled job quietly skips it.
            \App\Jobs\FetchMail::dispatchSync($account);
            $this->assertNull($account->fresh()->last_error);
        } finally {
            $lock->release();
        }
    }

    public function test_aliases_are_scoped_to_their_account(): void
    {
        $a = MailAccount::create(['name' => 'A', 'email' => 'a@example.com']);
        $b = MailAccount::create(['name' => 'B', 'email' => 'b@example.com']);

        $this->asAdmin()->post(route('admin.mail-accounts.aliases.store', $a), ['address' => 'Sales@Example.com', 'queue_id' => (string) $this->billing->id])->assertSessionHasNoErrors();
        $alias = $a->aliases()->firstOrFail();
        $this->assertSame('sales@example.com', $alias->address);

        $this->asAdmin()->delete(route('admin.mail-accounts.aliases.destroy', [$b, $alias]))->assertNotFound();
        $this->asAdmin()->delete(route('admin.mail-accounts.aliases.destroy', [$a, $alias]));
        $this->assertModelMissing($alias);
    }

    public function test_prefilter_rules_can_be_reordered_by_drag_and_drop(): void
    {
        foreach (['A', 'B', 'C', 'D'] as $i => $name) {
            PrefilterRule::create(['name' => $name, 'position' => $i + 1, 'active' => true,
                'conditions' => [['field' => 'sender', 'type' => 'contains', 'pattern' => strtolower($name)]], 'actions' => [['type' => 'trash']], 'stop_processing' => true]);
        }
        $rule = fn (string $name) => PrefilterRule::where('name', $name)->firstOrFail();
        $order = fn () => PrefilterRule::orderBy('position')->pluck('name')->implode('');

        $this->asAdmin()->postJson(route('admin.prefilter.move', $rule('D')), ['dropped' => true, 'before_id' => $rule('B')->id])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('ADBC', $order());

        $this->asAdmin()->postJson(route('admin.prefilter.move', $rule('A')), ['dropped' => true, 'before_id' => null])->assertOk();
        $this->assertSame('DBCA', $order());

        $this->asAdmin()->postJson(route('admin.prefilter.move', $rule('C')), ['dropped' => true, 'before_id' => $rule('D')->id])->assertOk();
        $this->assertSame('CDBA', $order());
        $this->assertSame([1, 2, 3, 4], PrefilterRule::orderBy('position')->pluck('position')->all());

        // The arrow buttons still work, and the page offers the drag handles.
        $this->asAdmin()->post(route('admin.prefilter.move', $rule('A')), ['direction' => 'up'])->assertRedirect();
        $this->assertSame('CDAB', $order());
        $this->asAdmin()->get(route('admin.prefilter.index'))->assertSee('data-sort-handle', false);

        $this->asAdmin()->postJson(route('admin.prefilter.move', $rule('A')), ['dropped' => true, 'before_id' => 999999])->assertStatus(422);
    }

    public function test_prefilter_rules_order_and_dry_run(): void
    {
        $account = MailAccount::create(['name' => 'Box', 'email' => 'support@helpdesk.example']);

        $this->asAdmin()->post(route('admin.prefilter.store'), [
            'name' => 'Partners to billing', 'active' => '1', 'match' => 'all', 'stop_processing' => '1',
            'conditions' => [
                ['field' => 'sender', 'type' => 'wildcard', 'pattern' => '*@partner.example'],
                ['field' => 'subject', 'type' => 'not_contains', 'pattern' => 'spam'],
                ['field' => '', 'type' => 'exact', 'pattern' => ''],
            ],
            'route' => 'queue', 'queue_id' => (string) $this->billing->id, 'classification' => 'non_human', 'tags' => 'Partner',
        ])->assertSessionHasNoErrors();
        $this->asAdmin()->post(route('admin.prefilter.store'), [
            'name' => 'Mailer header', 'active' => '1', 'match' => 'any', 'stop_processing' => '0',
            'conditions' => [['field' => 'header', 'header' => 'X-Mailer', 'type' => 'contains', 'pattern' => 'bulk']],
            'route' => '', 'classification' => 'newsletter',
        ])->assertSessionHasNoErrors();

        // Invalid rows, a queue route without a queue and a rule that does nothing are refused.
        $this->asAdmin()->post(route('admin.prefilter.store'), ['name' => 'Bad',
            'conditions' => [['field' => 'header', 'type' => 'exact', 'pattern' => 'x'], ['field' => 'sender', 'type' => 'exact', 'pattern' => ' ']],
            'route' => 'trash',
        ])->assertSessionHasErrors(['conditions.0.header', 'conditions.1.pattern']);
        $this->asAdmin()->post(route('admin.prefilter.store'), ['name' => 'Bad', 'conditions' => [['field' => 'sender', 'pattern' => 'x']],
            'route' => 'queue', 'classification' => 'nonsense',
        ])->assertSessionHasErrors(['queue_id', 'classification']);
        $this->asAdmin()->post(route('admin.prefilter.store'), ['name' => 'Bad'])->assertSessionHasErrors(['conditions', 'actions']);
        $this->assertSame(2, PrefilterRule::count());

        [$first, $second] = PrefilterRule::orderBy('position')->get();
        $this->assertTrue($first->match_all);
        $this->assertCount(2, $first->conditions);
        $this->assertSame([['type' => 'queue', 'queue_id' => $this->billing->id], ['type' => 'classify', 'classification' => 'non_human'],
            ['type' => 'tag', 'tags' => ['Partner']]], $first->actions);
        $this->assertFalse($second->match_all);
        $this->assertSame([['field' => 'header', 'header' => 'X-Mailer', 'type' => 'contains', 'pattern' => 'bulk']], $second->conditions);
        $this->assertSame([['type' => 'classify', 'classification' => UserClassification::Newsletter->value]], $second->actions);

        $this->asAdmin()->get(route('admin.prefilter.index'))->assertOk()
            ->assertSee(__('admin.prefilter.types.not_contains'))->assertSee('Billing');
        $this->asAdmin()->get(route('admin.prefilter.edit', $first))->assertOk()
            ->assertSee('value="*@partner.example"', false)
            // The stored route, queue and classification are preselected, each in its single field.
            ->assertSee('<option value="queue" selected>', false)
            ->assertSee('<option value="'.$this->billing->id.'" selected>', false)
            ->assertSee('<option value="non_human" selected>', false)
            ->assertDontSee('actions[', false);

        $this->asAdmin()->post(route('admin.prefilter.move', $second), ['direction' => 'up']);
        $this->assertSame(['Mailer header', 'Partners to billing'], PrefilterRule::orderBy('position')->pluck('name')->all());

        $raw = "From: Pat <pat@partner.example>\nTo: support@helpdesk.example\nSubject: Invoice question\n\nHello";
        $this->asAdmin()->post(route('admin.prefilter.test.run'), ['mail_account_id' => (string) $account->id, 'raw' => $raw])
            ->assertOk()
            ->assertSee('Billing')
            ->assertSee('Partners to billing')
            ->assertSee(__('admin.prefilter.reasons.rule'));

        // A dry run creates no customer and no ticket.
        $this->assertDatabaseMissing('users', ['email' => 'pat@partner.example']);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_event_rule_actions_and_webhook_secret_is_kept(): void
    {
        $this->asAdmin()->post(route('admin.event-rules.store'), [
            'name' => 'Notify CRM', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'conditions' => [['field' => 'queue_id', 'operator' => 'equals', 'value' => (string) $this->general->id], ['field' => '', 'operator' => 'equals', 'value' => '']],
            'actions' => [
                ['type' => 'webhook', 'url' => 'https://crm.example.com/hook', 'secret' => 's3cret'],
                ['type' => 'set_priority', 'priority' => '2'],
                ['type' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $rule = EventRule::with('actions')->firstOrFail();
        $this->assertCount(1, $rule->conditions);
        $this->assertSame(['webhook', 'set_priority'], $rule->actions->pluck('type')->all());
        $webhook = $rule->actions->first();
        $this->asAdmin()->get(route('admin.event-rules.edit', $rule))->assertOk()->assertDontSee('s3cret')->assertSee(__('admin.secret_kept'));

        // Saving again with an empty secret keeps it; removing an action deletes it.
        $this->asAdmin()->put(route('admin.event-rules.update', $rule), [
            'name' => 'Notify CRM', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'actions' => [
                ['id' => (string) $webhook->id, 'type' => 'webhook', 'url' => 'https://crm.example.com/hook2', 'secret' => ''],
                ['id' => (string) $rule->actions->last()->id, 'type' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $rule->load('actions');
        $this->assertCount(1, $rule->actions);
        $this->assertSame(['url' => 'https://crm.example.com/hook2', 'secret' => 's3cret', 'format' => 'standard'], $rule->actions->first()->config);
        $this->assertSame([], $rule->fresh()->conditions);
    }

    public function test_webhook_with_own_content_is_saved_and_checked(): void
    {
        $rule = fn (array $webhook) => [
            'name' => 'Chat', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'actions' => [['type' => 'webhook', 'url' => 'https://chat.example.com/hook'] + $webhook],
        ];
        $json = "{\"text\": \"New ticket {{ticket.number}}: {{ticket.subject}} ({{event}})\", \"priority\": {{ticket.priority}}}";

        // Broken JSON, a misspelt placeholder and empty content are refused.
        foreach ([
            ['format' => 'custom', 'content_type' => 'json', 'webhook_body' => '{"text": "{{ticket.subject}}"'],
            ['format' => 'custom', 'content_type' => 'json', 'webhook_body' => '{"text": "{{ticket.subjekt}}"}'],
            ['format' => 'custom', 'content_type' => 'text', 'webhook_body' => '  '],
        ] as $bad) {
            $this->asAdmin()->post(route('admin.event-rules.store'), $rule($bad))->assertSessionHasErrors('actions.0.type');
        }
        $this->assertDatabaseCount('event_rules', 0);

        $this->asAdmin()->post(route('admin.event-rules.store'), $rule(['format' => 'custom', 'content_type' => 'json', 'webhook_body' => $json]))
            ->assertSessionHasNoErrors();

        $saved = EventRule::with('actions')->firstOrFail();
        $this->assertSame(['url' => 'https://chat.example.com/hook', 'secret' => null, 'format' => 'custom', 'content_type' => 'json', 'body' => $json], $saved->actions->first()->config);

        // The edit form shows the content in the webhook field, not in the mail text.
        $this->asAdmin()->get(route('admin.event-rules.edit', $saved))->assertOk()
            ->assertSee('name="actions[0][webhook_body]" rows="7" class="mono" spellcheck="false" placeholder="'.e(__('admin.events.webhook_body_example')).'">'.e($json).'</textarea>', false);
    }

    public function test_event_rule_validation(): void
    {
        $this->asAdmin()->post(route('admin.event-rules.store'), [
            'name' => 'Bad', 'trigger' => 'ticket_created', 'position' => '0',
            'actions' => [
                ['type' => 'webhook', 'url' => 'https://user:pw@crm.example.com/'],
                ['type' => 'send_mail', 'to' => 'x@example.com'],
                ['type' => 'set_queue', 'queue_id' => '99999'],
            ],
        ])->assertSessionHasErrors(['actions.0.type', 'actions.1.type', 'actions.2.type']);

        $this->assertDatabaseCount('event_rules', 0);
    }

    public function test_api_keys_are_shown_once_and_can_be_revoked(): void
    {
        $response = $this->asAdmin()->post(route('admin.api-keys.store'), [
            'name' => 'Webshop', 'user_id' => (string) $this->operator->id, 'scopes' => ['tickets:read'], 'days' => '30',
        ])->assertSessionHasNoErrors();

        $plain = session('api_key_plain');
        $this->assertMatchesRegularExpression('/^tk_[a-z0-9]{8}_[A-Za-z0-9]{40}$/', $plain);

        $this->followRedirects($response)->assertSee($plain)->assertHeader('Cache-Control', 'no-store, private');
        $this->asAdmin()->get(route('admin.api-keys.index'))->assertDontSee($plain)
            ->assertSee($this->operator->name.' (Agent)')->assertDontSee('admin.user_types')
            ->assertSee(route('thunderbird.download'));

        $key = ApiKey::firstOrFail();
        $this->assertSame(['tickets:read'], $key->scopes);
        $this->assertTrue($key->expires_at->between(now()->addDays(29), now()->addDays(31)));
        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/statuses')->assertOk();

        $this->asAdmin()->delete(route('admin.api-keys.revoke', $key));
        $this->assertNotNull($key->fresh()->revoked_at);
        $this->withHeader('X-Api-Key', $plain)->getJson('/api/v1/statuses')->assertUnauthorized();

        $this->asAdmin()->post(route('admin.api-keys.store'), ['name' => 'X', 'user_id' => (string) $this->customer->id, 'scopes' => ['admin']])
            ->assertSessionHasErrors(['user_id', 'scopes.0']);
    }
}
