<?php

namespace Tests\Feature\Mail;

use App\Enums\UserClassification;
use App\Models\MailAlias;
use App\Models\PrefilterRule;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Settings;

class PrefilterTest extends InboundTestCase
{
    private Queue $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sales = Queue::create(['name' => 'Sales']);
    }

    /**
     * @param  list<array<string, mixed>>  $conditions
     * @param  list<array<string, mixed>>  $actions
     */
    private function rule(array $conditions, array $actions, array $attributes = []): PrefilterRule
    {
        return PrefilterRule::create($attributes + ['name' => 'rule '.uniqid(), 'conditions' => $conditions, 'actions' => $actions]);
    }

    private function when(string $field, string $pattern, string $type = 'exact', ?string $header = null): array
    {
        return ['field' => $field, 'type' => $type, 'pattern' => $pattern] + ($header ? ['header' => $header] : []);
    }

    private function toQueue(Queue $queue): array
    {
        return ['type' => 'queue', 'queue_id' => $queue->id];
    }

    public function test_alias_routes_by_destination_address(): void
    {
        MailAlias::create(['mail_account_id' => $this->account->id, 'address' => 'Sales@helpdesk.example', 'queue_id' => $this->sales->id]);

        $this->receive('sales.eml');

        $this->assertSame($this->sales->id, Ticket::first()->queue_id);
    }

    public function test_recipient_wildcard_rule_routes_to_queue(): void
    {
        $this->rule([$this->when('recipient', 'sales*@helpdesk.example', 'wildcard')], [$this->toQueue($this->sales)]);

        $this->receive('sales.eml');
        $this->receive('new-ticket.eml');

        $this->assertSame([$this->sales->id, $this->general->id], Ticket::orderBy('id')->pluck('queue_id')->all());
    }

    public function test_sender_exact_rule_can_trash(): void
    {
        $this->rule([$this->when('sender', 'CAROL@bigcorp.example')], [['type' => 'trash']]);

        $this->assertSame('trashed', $this->receive('sales.eml'));
    }

    public function test_subject_contains_and_header_rules(): void
    {
        $vip = Queue::create(['name' => 'VIP']);
        $this->rule([$this->when('header', 'gold', 'exact', 'X-Customer-Tier')], [$this->toQueue($vip)], ['position' => 1]);
        $this->rule([$this->when('subject', 'QUOTE', 'contains')], [$this->toQueue($this->sales)], ['position' => 2]);

        $this->receive('sales.eml');

        // First matching rule wins.
        $this->assertSame($vip->id, Ticket::first()->queue_id);
    }

    public function test_classify_rule_continues_and_updates_known_senders(): void
    {
        User::factory()->create(['email' => 'carol@bigcorp.example']);
        $this->rule([$this->when('sender', '*@bigcorp.example', 'wildcard')], [['type' => 'classify', 'classification' => 'non_human']],
            ['stop_processing' => false, 'position' => 1]);
        $this->rule([$this->when('recipient', 'sales@helpdesk.example')], [$this->toQueue($this->sales)], ['position' => 2]);

        $this->receive('sales.eml');

        $this->assertSame($this->sales->id, Ticket::first()->queue_id);
        $this->assertSame(UserClassification::NonHuman, User::where('email', 'carol@bigcorp.example')->first()->classification);
    }

    public function test_stop_processing_halts_later_rules(): void
    {
        $this->rule([$this->when('sender', 'carol@bigcorp.example')], [['type' => 'classify', 'classification' => 'non_human']], ['position' => 1]);
        $this->rule([$this->when('recipient', 'sales@helpdesk.example')], [['type' => 'trash']], ['position' => 2]);

        $this->assertSame('created', $this->receive('sales.eml'));
    }

    public function test_rules_for_other_accounts_are_ignored(): void
    {
        $other = \App\Models\MailAccount::create(['name' => 'Other', 'email' => 'other@helpdesk.example']);
        $this->rule([$this->when('sender', 'carol@bigcorp.example')], [['type' => 'trash']], ['mail_account_id' => $other->id]);

        $this->assertSame('created', $this->receive('sales.eml'));
    }

    public function test_all_conditions_must_match_unless_any_is_chosen(): void
    {
        $conditions = [$this->when('sender', '*@bigcorp.example', 'wildcard'), $this->when('subject', 'invoice', 'contains')];
        $all = $this->rule($conditions, [['type' => 'trash']]);

        $this->assertSame('created', $this->receive('sales.eml'), 'the subject does not match');

        $all->update(['match_all' => false]);
        $this->assertSame('trashed', $this->receive('sales.eml', ['sales-1@' => 'sales-2@']));
    }

    public function test_negated_conditions(): void
    {
        $prefilter = app(\App\Mail\Inbound\Prefilter::class);
        $message = app(\App\Mail\Inbound\MessageParser::class)->fromRaw(file_get_contents(base_path('tests/Fixtures/mail/new-ticket.eml')));
        $holds = fn (array $condition) => $prefilter->conditionMatches($condition, $message);

        $this->assertTrue($holds($this->when('subject', 'invoice', 'not_contains')));
        $this->assertFalse($holds($this->when('subject', 'PRINTER', 'not_contains')));
        $this->assertTrue($holds($this->when('sender', 'bob@customer.example', 'not_exact')));
        $this->assertFalse($holds($this->when('sender', 'alice@customer.example', 'not_exact')));
        $this->assertFalse($holds($this->when('sender', '*@customer.example', 'not_wildcard')));
        // A missing header contains nothing.
        $this->assertTrue($holds($this->when('header', 'gold', 'not_contains', 'X-Customer-Tier')));
        $this->assertFalse($holds($this->when('header', 'gold', 'contains', 'X-Customer-Tier')));
        // Several recipients (To and Cc): positive when one matches, negated only when none does.
        $this->assertTrue($holds($this->when('recipient', 'boss@customer.example')));
        $this->assertFalse($holds($this->when('recipient', 'boss@customer.example', 'not_exact')));
        $this->assertTrue($holds($this->when('recipient', 'nobody@customer.example', 'not_exact')));
    }

    public function test_one_rule_can_classify_route_and_tag(): void
    {
        $this->rule([$this->when('sender', '*@bigcorp.example', 'wildcard'), $this->when('subject', 'invoice', 'not_contains')], [
            ['type' => 'classify', 'classification' => 'non_human'],
            $this->toQueue($this->sales),
            ['type' => 'tag', 'tags' => ['Partner']],
            ['type' => 'trash'], // The rule already routed: ignored.
        ]);

        $this->assertSame('created', $this->receive('sales.eml'));

        $ticket = Ticket::first();
        $this->assertSame($this->sales->id, $ticket->queue_id);
        $this->assertSame(['Partner'], $ticket->tags()->pluck('name')->all());
        $this->assertSame(UserClassification::NonHuman, User::where('email', 'carol@bigcorp.example')->first()->classification);
    }

    public function test_a_deleted_queue_in_a_rule_is_skipped(): void
    {
        $gone = Queue::create(['name' => 'Gone']);
        $this->rule([$this->when('sender', 'carol@bigcorp.example')], [$this->toQueue($gone)], ['stop_processing' => false, 'position' => 1]);
        $this->rule([$this->when('sender', 'carol@bigcorp.example')], [$this->toQueue($this->sales)], ['position' => 2]);
        $gone->delete();

        $this->receive('sales.eml');

        $this->assertSame($this->sales->id, Ticket::first()->queue_id);
    }

    public function test_newsletters_are_detected_and_follow_the_setting(): void
    {
        $this->receive('newsletter.eml');
        $this->assertSame($this->general->id, Ticket::first()->queue_id);
        $this->assertSame(UserClassification::Newsletter, User::where('email', 'news@shop.example')->first()->classification);

        app(Settings::class)->set('prefilter_newsletter_target', 'trash');
        $this->assertSame('trashed', $this->receive('newsletter.eml', ['nl-1@' => 'nl-2@']));
    }

    public function test_spam_can_be_sent_to_a_queue_instead_of_trash(): void
    {
        $quarantine = Queue::create(['name' => 'Quarantine']);
        app(Settings::class)->set('prefilter_spam_target', $quarantine->id);

        $this->assertSame('created', $this->receive('spam.eml'));
        $this->assertSame($quarantine->id, Ticket::first()->queue_id);
    }

    public function test_known_spammer_is_trashed_without_spam_headers(): void
    {
        User::factory()->create(['email' => 'carol@bigcorp.example', 'classification' => UserClassification::Spam]);

        $this->assertSame('trashed', $this->receive('sales.eml'));
    }

    public function test_auto_replies_mark_new_senders_as_non_human(): void
    {
        $this->receive('autoreply.eml');

        $this->assertSame(UserClassification::NonHuman, User::where('email', 'bob@customer.example')->first()->classification);
    }
}
