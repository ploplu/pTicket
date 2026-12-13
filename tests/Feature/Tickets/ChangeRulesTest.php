<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Jobs\CallWebhook;
use App\Models\EventRule;
use App\Models\TicketStatus;
use App\Models\User;
use App\Tickets\TicketService;
use Illuminate\Support\Facades\Queue as JobQueue;

/**
 * Event rules for "a ticket is changed" and "a ticket is moved to the trash".
 */
class ChangeRulesTest extends TicketTestCase
{
    private function rule(string $trigger, string $type, array $config, array $conditions = [], int $position = 0): EventRule
    {
        $rule = EventRule::create(['name' => $trigger.' '.$type, 'trigger' => $trigger, 'conditions' => $conditions, 'position' => $position]);
        $rule->actions()->create(['type' => $type, 'config' => $config]);

        return $rule;
    }

    public function test_staff_changes_run_the_changed_rules_once_per_save(): void
    {
        $this->rule('ticket_updated', 'add_tags', ['tags' => ['touched']]);
        $this->rule('ticket_updated', 'set_priority', ['priority' => 1], [['field' => 'changed', 'operator' => 'equals', 'value' => 'queue']]);
        $this->rule('ticket_trashed', 'add_tags', ['tags' => ['trashed']]);
        $this->operator->groups()->first()->queues()->attach($this->billing);
        $ticket = $this->ticket();

        // Priority only: the first rule runs, the queue rule does not.
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['priority' => 4])->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(['touched'], $ticket->tags()->pluck('name')->all());
        $this->assertSame(4, $ticket->priority);

        // Queue: the "changed is queue" rule runs as well.
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['queue_id' => $this->billing->id])->assertSessionHasNoErrors();
        $this->assertSame(1, $ticket->fresh()->priority);

        // Nothing changed: no rule runs.
        $ticket->changeTags(replace: []);
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['queue_id' => $this->billing->id]);
        $this->assertSame([], $ticket->tags()->pluck('name')->all());
    }

    public function test_the_trash_runs_only_the_trash_rules(): void
    {
        JobQueue::fake();
        $this->rule('ticket_updated', 'add_tags', ['tags' => ['touched']]);
        $this->rule('ticket_trashed', 'webhook', ['url' => 'https://hooks.example/trash', 'format' => 'standard']);
        $ticket = $this->ticket([], TicketState::Open);

        $this->actingAs($this->operator)->delete(route('tickets.destroy', $ticket))->assertRedirect();

        $this->assertSame(TicketState::Deleted, $ticket->fresh()->state());
        $this->assertSame([], $ticket->tags()->pluck('name')->all());
        JobQueue::assertPushed(CallWebhook::class, fn (CallWebhook $job) => $job->event === 'ticket_trashed'
            && $job->payload['event'] === 'ticket_trashed' && $job->payload['changed'] === ['status']);
    }

    public function test_rule_actions_and_ticket_creation_do_not_raise_change_rules(): void
    {
        // A rule that changes the ticket itself would loop if its change counted.
        $this->rule('ticket_updated', 'set_priority', ['priority' => 5], [], 1);
        $this->rule('ticket_updated', 'add_tags', ['tags' => ['seen']], [], 2);
        $this->rule('ticket_trashed', 'add_tags', ['tags' => ['trashed']]);
        $trash = TicketStatus::where('state', 'deleted')->firstOrFail();
        $this->rule('ticket_created', 'set_status', ['status_id' => $trash->id]);

        // Created by hand with an owner: "created" only; its trash rule moves it to the trash without raising "trashed".
        app(TicketService::class)->create(['customer_email' => 'x@example.com', 'subject' => 'Hi', 'queue_id' => $this->general->id,
            'source' => 'phone', 'body' => 'Hello', 'owner_id' => $this->operator->id], $this->operator);
        $created = \App\Models\Ticket::where('subject', 'Hi')->sole();
        $this->assertSame(TicketState::Deleted, $created->state());
        $this->assertSame([], $created->tags()->pluck('name')->all());
        $this->assertSame(3, $created->priority);

        // A staff change: both "changed" rules run once, neither raises them again.
        $ticket = $this->ticket([], TicketState::Open);
        app(TicketService::class)->update($ticket, ['priority' => 2], $this->operator);
        $ticket->refresh();
        $this->assertSame(5, $ticket->priority);
        $this->assertSame(['seen'], $ticket->tags()->pluck('name')->all());
    }

    public function test_a_bulk_edit_runs_the_rules_for_each_ticket(): void
    {
        $this->rule('ticket_updated', 'add_tags', ['tags' => ['status-changed']], [['field' => 'changed', 'operator' => 'equals', 'value' => 'status']]);
        [$one, $two] = [$this->ticket([], TicketState::Open), $this->ticket([], TicketState::Open)];
        $closed = TicketStatus::where('state', 'closed')->firstOrFail();

        $this->actingAs($this->operator)->post(route('tickets.bulk'), ['ids' => [$one->id, $two->id], 'status_id' => $closed->id]);

        $this->assertSame(['status-changed'], $one->tags()->pluck('name')->all());
        $this->assertSame(['status-changed'], $two->tags()->pluck('name')->all());
    }

    public function test_the_rule_form_offers_the_new_triggers_and_condition(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->actingAs($admin)->get(route('admin.event-rules.create'))->assertOk()
            ->assertSee(__('admin.events.triggers.ticket_updated'))
            ->assertSee(__('admin.events.triggers.ticket_trashed'))
            ->assertSee('<option value="changed"', false);

        $this->actingAs($admin)->post(route('admin.event-rules.store'), [
            'name' => 'Owner changed', 'trigger' => 'ticket_updated', 'active' => '1', 'position' => '0',
            'conditions' => [['field' => 'changed', 'operator' => 'in', 'value' => 'owner, queue']],
            'actions' => [['type' => 'set_priority', 'priority' => '2']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('ticket_updated', EventRule::where('name', 'Owner changed')->sole()->trigger);
    }
}
