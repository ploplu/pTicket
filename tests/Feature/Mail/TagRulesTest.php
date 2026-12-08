<?php

namespace Tests\Feature\Mail;

use App\Events\Rules\EventRuleEngine;
use App\Models\EventRule;
use App\Models\PrefilterRule;
use App\Models\Queue;
use App\Models\Ticket;

class TagRulesTest extends InboundTestCase
{
    private function prefilter(array $attributes): PrefilterRule
    {
        return PrefilterRule::create($attributes + [
            'name' => 'r', 'active' => true, 'match_field' => 'sender', 'match_type' => 'wildcard',
            'pattern' => '*@customer.example', 'stop_processing' => false,
        ]);
    }

    private function eventRule(array $conditions, string $type, array $config, int $position = 0): EventRule
    {
        $rule = EventRule::create(['name' => $type, 'trigger' => 'ticket_created', 'conditions' => $conditions, 'position' => $position]);
        $rule->actions()->create(['type' => $type, 'config' => $config]);

        return $rule;
    }

    public function test_prefilter_rules_tag_new_tickets_and_replies_and_still_route(): void
    {
        $billing = Queue::create(['name' => 'Billing']);
        $this->prefilter(['name' => 'Tag customers', 'action' => 'tag', 'tags' => ['Customer', 'VIP']]);
        $this->prefilter(['name' => 'Printers', 'match_field' => 'subject', 'match_type' => 'contains', 'pattern' => 'printer',
            'action' => 'queue', 'target_queue_id' => $billing->id, 'tags' => ['hardware', 'vip'], 'stop_processing' => true]);
        // Never reached: the rule before it stops processing.
        $this->prefilter(['name' => 'After stop', 'action' => 'tag', 'tags' => ['late']]);

        $this->receive('new-ticket.eml');

        $ticket = Ticket::latest('id')->firstOrFail();
        $this->assertSame($billing->id, $ticket->queue_id, 'tagging does not change routing');
        $this->assertSame(['Customer', 'hardware', 'VIP'], $ticket->tags()->pluck('name')->all());

        // A reply to the thread is tagged by matching rules as well, without duplicates.
        PrefilterRule::where('name', 'Tag customers')->update(['tags' => json_encode(['Customer', 'Follow-up'])]);
        $this->receive('reply-header.eml');
        $this->assertSame(['Customer', 'Follow-up', 'hardware', 'VIP'], $ticket->tags()->pluck('name')->all());
    }

    public function test_event_rules_add_and_remove_tags_and_can_test_for_them(): void
    {
        $this->prefilter(['name' => 'VIPs', 'action' => 'tag', 'tags' => ['VIP']]);
        $this->eventRule([], 'add_tags', ['tags' => ['From mail', 'triage']], 1);
        // Sees both the pre-filter's tag and the one the first rule just added.
        $this->eventRule([['field' => 'tags', 'operator' => 'equals', 'value' => 'vip'], ['field' => 'tags', 'operator' => 'in', 'value' => 'x, triage']],
            'set_priority', ['priority' => 1], 2);
        $this->eventRule([['field' => 'tags', 'operator' => 'equals', 'value' => 'triage']], 'remove_tags', ['tags' => ['TRIAGE']], 3);
        $this->eventRule([['field' => 'tags', 'operator' => 'not_equals', 'value' => 'vip']], 'set_priority', ['priority' => 5], 4);

        $this->receive('new-ticket.eml');

        $ticket = Ticket::latest('id')->firstOrFail();
        $this->assertSame(['From mail', 'VIP'], $ticket->tags()->pluck('name')->all());
        $this->assertSame(1, $ticket->priority);

        $payload = app(EventRuleEngine::class)->payload('ticket_created', $ticket, null);
        $this->assertSame(['From mail', 'VIP'], $payload['ticket']['tags']);
    }

    public function test_rule_forms_store_tags_and_require_them_where_needed(): void
    {
        $admin = \App\Models\User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->actingAs($admin)->post(route('admin.prefilter.store'), [
            'name' => 'Only tags', 'active' => '1', 'match_field' => 'sender', 'match_type' => 'contains', 'pattern' => 'x', 'action' => 'tag', 'tags' => ' ',
        ])->assertSessionHasErrors('tags');

        $this->actingAs($admin)->post(route('admin.prefilter.store'), [
            'name' => 'Route and tag', 'active' => '1', 'match_field' => 'sender', 'match_type' => 'contains', 'pattern' => 'x',
            'action' => 'queue', 'target_queue_id' => (string) $this->general->id, 'tags' => 'Partner, partner, Q4',
        ])->assertSessionHasNoErrors();
        $this->assertSame(['Partner', 'Q4'], PrefilterRule::where('name', 'Route and tag')->firstOrFail()->tags);
        $this->actingAs($admin)->get(route('admin.prefilter.index'))->assertSee('<span class="tag">Partner</span>', false);

        $this->actingAs($admin)->post(route('admin.event-rules.store'), [
            'name' => 'Tagger', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'actions' => [['type' => 'add_tags', 'tags' => '']],
        ])->assertSessionHasErrors('actions.0.type');

        $this->actingAs($admin)->post(route('admin.event-rules.store'), [
            'name' => 'Tagger', 'trigger' => 'ticket_created', 'active' => '1', 'position' => '0',
            'conditions' => [['field' => 'tags', 'operator' => 'equals', 'value' => 'vip']],
            'actions' => [['type' => 'add_tags', 'tags' => 'Seen, seen'], ['type' => 'remove_tags', 'tags' => 'New']],
        ])->assertSessionHasNoErrors();

        $rule = EventRule::where('name', 'Tagger')->firstOrFail();
        $this->assertSame([['type' => 'add_tags', 'config' => ['tags' => ['Seen']]], ['type' => 'remove_tags', 'config' => ['tags' => ['New']]]],
            $rule->actions()->orderBy('position')->get()->map(fn ($a) => ['type' => $a->type, 'config' => $a->config])->all());
        $this->actingAs($admin)->get(route('admin.event-rules.edit', $rule))->assertOk()->assertSee('value="Seen"', false);
    }
}
