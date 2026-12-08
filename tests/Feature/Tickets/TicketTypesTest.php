<?php

namespace Tests\Feature\Tickets;

use App\Events\Rules\EventRuleEngine;
use App\Models\EventRule;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use App\Tickets\TicketColumns;

class TicketTypesTest extends TicketTestCase
{
    public function test_types_are_seeded_and_new_tickets_get_the_default(): void
    {
        $this->assertSame(['incident', 'problem', 'request', 'task', 'unclassified'], TicketType::orderBy('position')->pluck('slug')->all());
        $this->assertSame('Unclassified', $this->ticket()->type->name);

        // Created by hand with a type.
        $incident = TicketType::where('slug', 'incident')->sole();
        $this->actingAs($this->operator)->get(route('tickets.create'))->assertOk()->assertSee('🔥 Incident');
        $this->actingAs($this->operator)->post(route('tickets.store'), [
            'source' => 'phone', 'customer_email' => 'x@example.com', 'subject' => 'Server down', 'queue_id' => $this->general->id,
            'priority' => 1, 'type_id' => $incident->id, 'format' => 'text', 'body' => 'Down.',
        ])->assertSessionHasNoErrors();
        $this->assertSame($incident->id, Ticket::where('subject', 'Server down')->sole()->type_id);
    }

    public function test_staff_change_the_type_and_it_shows_in_the_list(): void
    {
        $ticket = $this->ticket(['subject' => 'Printer']);
        $problem = TicketType::where('slug', 'problem')->sole();

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertOk()->assertSee('<span class="type-badge">❔ Unclassified</span>', false);
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['type_id' => $problem->id])->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame($problem->id, $ticket->type_id);
        $this->assertSame(['Unclassified', 'Problem'], [$ticket->history->last()->old_value, $ticket->history->last()->new_value]);

        app(TicketColumns::class)->save(['number', 'type']);
        $this->get(route('tickets.index'))->assertSee('🧩 Problem');
        $this->assertStringContainsString(';Problem', $this->get(route('tickets.export', ['format' => 'csv']))->getContent());
    }

    public function test_event_rules_check_and_set_the_type(): void
    {
        $task = TicketType::where('slug', 'task')->sole();
        $rule = EventRule::create(['name' => 'Tasks', 'trigger' => 'ticket_created', 'conditions' => [['field' => 'type', 'operator' => 'equals', 'value' => 'unclassified']]]);
        $rule->actions()->create(['type' => 'set_type', 'config' => ['type_id' => $task->id]]);

        $ticket = $this->ticket();
        app(EventRuleEngine::class)->run('ticket_created', $ticket);
        $this->assertSame($task->id, $ticket->fresh()->type_id);
    }

    public function test_admins_manage_types(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($this->operator)->get(route('admin.types.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.types.index'))->assertOk()->assertSee('Incident')->assertSee(__('admin.types.default'));

        $this->actingAs($admin)->post(route('admin.types.store'), ['name' => 'Change request', 'icon' => '🔁', 'position' => '60', 'active' => '1', 'is_default' => '1'])
            ->assertSessionHasNoErrors();
        $change = TicketType::where('name', 'Change request')->sole();
        $this->assertSame('change_request', $change->slug);
        $this->assertSame([$change->id], TicketType::where('is_default', true)->pluck('id')->all()); // the only default now

        // The default cannot be deleted; deleting another moves its tickets to the default.
        $this->actingAs($admin)->delete(route('admin.types.destroy', $change))->assertSessionHasErrors('type');
        $incident = TicketType::where('slug', 'incident')->sole();
        $ticket = $this->ticket(['type_id' => $incident->id]);
        $this->actingAs($admin)->delete(route('admin.types.destroy', $incident))->assertSessionHasNoErrors();
        $this->assertSame($change->id, $ticket->fresh()->type_id);

        $this->actingAs($admin)->post(route('admin.types.store'), ['name' => 'X', 'slug' => 'Bad Slug!', 'position' => '1'])->assertSessionHasErrors('slug');
    }
}
