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

    private function rule(array $attributes): PrefilterRule
    {
        return PrefilterRule::create($attributes + ['name' => 'rule '.uniqid()]);
    }

    public function test_alias_routes_by_destination_address(): void
    {
        MailAlias::create(['mail_account_id' => $this->account->id, 'address' => 'Sales@helpdesk.example', 'queue_id' => $this->sales->id]);

        $this->receive('sales.eml');

        $this->assertSame($this->sales->id, Ticket::first()->queue_id);
    }

    public function test_recipient_wildcard_rule_routes_to_queue(): void
    {
        $this->rule(['match_field' => 'recipient', 'match_type' => 'wildcard', 'pattern' => 'sales*@helpdesk.example', 'action' => 'queue', 'target_queue_id' => $this->sales->id]);

        $this->receive('sales.eml');
        $this->receive('new-ticket.eml');

        $this->assertSame([$this->sales->id, $this->general->id], Ticket::orderBy('id')->pluck('queue_id')->all());
    }

    public function test_sender_exact_rule_can_trash(): void
    {
        $this->rule(['match_field' => 'sender', 'match_type' => 'exact', 'pattern' => 'CAROL@bigcorp.example', 'action' => 'trash']);

        $this->assertSame('trashed', $this->receive('sales.eml'));
    }

    public function test_subject_contains_and_header_rules(): void
    {
        $vip = Queue::create(['name' => 'VIP']);
        $this->rule(['match_field' => 'header', 'header_name' => 'X-Customer-Tier', 'pattern' => 'gold', 'action' => 'queue', 'target_queue_id' => $vip->id, 'position' => 1]);
        $this->rule(['match_field' => 'subject', 'match_type' => 'contains', 'pattern' => 'QUOTE', 'action' => 'queue', 'target_queue_id' => $this->sales->id, 'position' => 2]);

        $this->receive('sales.eml');

        // First matching rule wins.
        $this->assertSame($vip->id, Ticket::first()->queue_id);
    }

    public function test_classify_rule_continues_and_updates_known_senders(): void
    {
        User::factory()->create(['email' => 'carol@bigcorp.example']);
        $this->rule(['match_field' => 'sender', 'match_type' => 'wildcard', 'pattern' => '*@bigcorp.example', 'action' => 'classify',
            'classification' => 'non_human', 'stop_processing' => false, 'position' => 1]);
        $this->rule(['match_field' => 'recipient', 'pattern' => 'sales@helpdesk.example', 'action' => 'queue', 'target_queue_id' => $this->sales->id, 'position' => 2]);

        $this->receive('sales.eml');

        $this->assertSame($this->sales->id, Ticket::first()->queue_id);
        $this->assertSame(UserClassification::NonHuman, User::where('email', 'carol@bigcorp.example')->first()->classification);
    }

    public function test_stop_processing_halts_later_rules(): void
    {
        $this->rule(['match_field' => 'sender', 'pattern' => 'carol@bigcorp.example', 'action' => 'classify', 'classification' => 'non_human', 'position' => 1]);
        $this->rule(['match_field' => 'recipient', 'pattern' => 'sales@helpdesk.example', 'action' => 'trash', 'position' => 2]);

        $this->assertSame('created', $this->receive('sales.eml'));
    }

    public function test_rules_for_other_accounts_are_ignored(): void
    {
        $other = \App\Models\MailAccount::create(['name' => 'Other', 'email' => 'other@helpdesk.example']);
        $this->rule(['mail_account_id' => $other->id, 'match_field' => 'sender', 'pattern' => 'carol@bigcorp.example', 'action' => 'trash']);

        $this->assertSame('created', $this->receive('sales.eml'));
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
