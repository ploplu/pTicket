<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\CustomField;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;

class TicketScreensTest extends TicketTestCase
{
    public function test_list_shows_only_accessible_queues(): void
    {
        $mine = $this->ticket(['subject' => 'Visible one']);
        $this->ticket(['subject' => 'Billing secret', 'queue_id' => $this->billing->id]);

        $this->actingAs($this->operator)->get(route('tickets.index'))
            ->assertOk()
            ->assertSee('Visible one')
            ->assertDontSee('Billing secret')
            ->assertSee(route('tickets.show', $mine), false);
    }

    public function test_predefined_filters_state_and_search(): void
    {
        $this->ticket(['subject' => 'Owned by me', 'owner_id' => $this->operator->id]);
        $this->ticket(['subject' => 'Nobody owns this']);
        $this->ticket(['subject' => 'Already closed'], TicketState::Closed);

        $this->actingAs($this->operator);

        $this->get(route('tickets.index', ['filter' => 'mine']))->assertSee('Owned by me')->assertDontSee('Nobody owns this');
        $this->get(route('tickets.index', ['filter' => 'unassigned']))->assertSee('Nobody owns this')->assertDontSee('Owned by me');
        $this->get(route('tickets.index', ['filter' => 'queue-'.$this->general->id]))->assertSee('Owned by me');
        $this->get(route('tickets.index'))->assertDontSee('Already closed');
        $this->get(route('tickets.index', ['state' => 'closed']))->assertSee('Already closed')->assertDontSee('Owned by me');
        $this->get(route('tickets.index', ['state' => 'all']))->assertSee('Already closed')->assertSee('Owned by me');
        $this->get(route('tickets.index', ['q' => 'nobody']))->assertSee('Nobody owns this')->assertDontSee('Owned by me');
        $this->get(route('tickets.index', ['q' => 'carl@customer']))->assertSee('Owned by me');
    }

    public function test_sidebar_counts_active_tickets_per_filter(): void
    {
        $this->ticket(['owner_id' => $this->operator->id]);
        $this->ticket();
        $this->ticket([], TicketState::Closed);

        $sidebar = collect(app(\App\Tickets\TicketFilters::class)->sidebar($this->operator))->keyBy('key');

        $this->assertSame(2, $sidebar['all']['count']);
        $this->assertSame(1, $sidebar['mine']['count']);
        $this->assertSame(1, $sidebar['unassigned']['count']);
        $this->assertSame(2, $sidebar['queue-'.$this->general->id]['count']);
        $this->assertSame('📥', $sidebar['all']['icon']);
        $this->assertArrayNotHasKey('queue-'.$this->billing->id, $sidebar->all());
    }

    public function test_customers_and_other_queues_are_refused(): void
    {
        $foreign = $this->ticket(['queue_id' => $this->billing->id]);

        $this->actingAs($this->customer)->get(route('tickets.index'))->assertForbidden();
        $this->actingAs($this->operator)->get(route('tickets.show', $foreign))->assertForbidden();
        $this->actingAs($this->operator)->patch(route('tickets.update', $foreign), ['priority' => 1])->assertForbidden();
    }

    public function test_ticket_view_renders_timeline_and_properties(): void
    {
        $ticket = $this->ticket(['subject' => 'Printer on fire']);
        $this->inbound($ticket);
        $ticket->articles()->create(['type' => 'note', 'author_id' => $this->operator->id, 'body_text' => 'Called the fire brigade']);

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee('Printer on fire')
            ->assertSee('My printer is on fire.')
            ->assertSee('Called the fire brigade')
            ->assertSee(__('tickets.type.note'));
    }

    public function test_update_several_properties_at_once_with_history(): void
    {
        $sub = Queue::create(['name' => 'General EU', 'parent_id' => $this->general->id]);
        $field = CustomField::create(['key' => 'serial', 'label' => 'Serial number', 'queue_id' => $this->general->id]);
        $ticket = $this->ticket();
        $open = TicketStatus::forState(TicketState::Open);

        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), [
            'status_id' => $open->id,
            'owner_id' => $this->operator->id,
            'queue_id' => $sub->id,
            'priority' => 1,
            'fields' => [$field->id => 'SN-123'],
        ])->assertRedirect(route('tickets.show', $ticket))->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame(TicketState::Open, $ticket->state());
        $this->assertSame($this->operator->id, $ticket->owner_id);
        $this->assertSame($sub->id, $ticket->queue_id);
        $this->assertSame(1, $ticket->priority);
        $this->assertSame('SN-123', $ticket->fieldValues()->first()->value); // inherited from the parent queue

        // Moving or assigning a ticket starts its history even while it is new.
        $changes = ['queue_changed', 'owner_changed', 'priority_changed', 'field_changed', 'status_changed'];
        $this->assertSame($changes, $ticket->history->pluck('action')->all());
        $this->assertSame(['General', 'General EU'], [$ticket->history[0]->old_value, $ticket->history[0]->new_value]);
        $this->assertSame([null, 'Olivia Operator'], [$ticket->history[1]->old_value, $ticket->history[1]->new_value]);

        $this->patch(route('tickets.update', $ticket), ['priority' => 4]);
        $this->assertSame([...$changes, 'priority_changed'], $ticket->fresh()->history->pluck('action')->all());

        // The history reads as words, not as raw field names.
        $this->get(route('tickets.show', $ticket))->assertSee('General EU')->assertSee(__('tickets.unassigned'))
            ->assertSee(__('tickets.history_actions.owner_changed.label'))->assertSee(__('tickets.priorities.4'));
    }

    public function test_changes_to_a_new_ticket_without_moving_or_assigning_stay_unrecorded(): void
    {
        $ticket = $this->ticket();
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['priority' => 2]);
        $this->assertSame([], $ticket->fresh()->history->pluck('action')->all());
    }

    public function test_invalid_changes_are_rejected(): void
    {
        $ticket = $this->ticket();
        $outsider = User::factory()->operator()->create();
        $required = CustomField::create(['key' => 'n', 'label' => 'Count', 'type' => 'number', 'required' => true]);

        $this->actingAs($this->operator);
        $this->patch(route('tickets.update', $ticket), ['owner_id' => $outsider->id])->assertSessionHasErrors('owner_id');
        $this->patch(route('tickets.update', $ticket), ['queue_id' => $this->billing->id])->assertSessionHasErrors('queue_id');
        $this->patch(route('tickets.update', $ticket), ['fields' => [$required->id => 'abc']])->assertSessionHasErrors('fields.'.$required->id);

        $ticket->transitionTo(TicketStatus::forState(TicketState::Deleted));
        $this->patch(route('tickets.update', $ticket), ['status_id' => TicketStatus::forState(TicketState::Open)->id])
            ->assertSessionHasErrors('status_id');
    }

    public function test_closed_tickets_reopen_but_deleted_do_not(): void
    {
        $ticket = $this->ticket([], TicketState::Closed);
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['status_id' => TicketStatus::forState(TicketState::Open)->id])
            ->assertSessionHasNoErrors();

        // Deleting is a real button in the ticket header (with a confirmation), not a link.
        $this->get(route('tickets.show', $ticket))
            ->assertSee('<button type="submit" class="btn btn-danger">🗑 '.__('tickets.delete').'</button>', false)
            ->assertSee('data-confirm="'.e(__('tickets.delete_confirm')).'"', false)
            ->assertDontSee('btn-link danger', false);

        $this->delete(route('tickets.destroy', $ticket))->assertRedirect(route('tickets.index'));
        $this->assertSame(TicketState::Deleted, $ticket->fresh()->state());
        $this->get(route('tickets.show', $ticket))->assertDontSee(__('tickets.delete').'</button>', false);
    }

    public function test_bulk_update_skips_tickets_the_user_cannot_change(): void
    {
        $a = $this->ticket();
        $b = $this->ticket();
        $foreign = $this->ticket(['queue_id' => $this->billing->id]);
        $field = CustomField::create(['key' => 'region', 'label' => 'Region']);

        $this->actingAs($this->operator)->post(route('tickets.bulk'), [
            'ids' => [$a->id, $b->id, $foreign->id],
            'status_id' => TicketStatus::forState(TicketState::Paused)->id,
            'owner_id' => (string) $this->operator->id,
            'priority' => 2,
            'field_id' => $field->id,
            'field_value' => 'EU',
        ])->assertSessionHas('status', __('tickets.bulk_done', ['count' => 2]))
            ->assertSessionHasErrors('bulk');

        foreach ([$a, $b] as $ticket) {
            $ticket->refresh();
            $this->assertSame(TicketState::Paused, $ticket->state());
            $this->assertSame($this->operator->id, $ticket->owner_id);
            $this->assertSame(2, $ticket->priority);
            $this->assertSame('EU', $ticket->fieldValues()->first()->value);
        }

        $this->assertSame(TicketState::New, $foreign->fresh()->state());
    }

    public function test_bulk_unassign(): void
    {
        $ticket = $this->ticket(['owner_id' => $this->operator->id]);

        $this->actingAs($this->operator)->post(route('tickets.bulk'), ['ids' => [$ticket->id], 'owner_id' => 'none']);

        $this->assertNull($ticket->fresh()->owner_id);
    }

    public function test_phone_ticket_creation(): void
    {
        $this->actingAs($this->operator)->post(route('tickets.store'), [
            'source' => 'phone',
            'customer_email' => 'New.Caller@Example.com',
            'customer_name' => 'New Caller',
            'subject' => 'Called about invoices',
            'queue_id' => $this->general->id,
            'priority' => 2,
            'format' => 'text',
            'body' => 'Customer called, wants a copy.',
            'owner_id' => $this->operator->id,
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::where('subject', 'Called about invoices')->firstOrFail();
        $this->assertSame('phone', $ticket->source);
        $this->assertSame('new.caller@example.com', $ticket->customer->email);
        $this->assertSame($this->operator->id, $ticket->owner_id);
        $this->assertSame('phone', $ticket->articles->first()->type);
        $this->assertSame(TicketState::New, $ticket->state());
    }

    public function test_cannot_create_tickets_in_foreign_queues(): void
    {
        $this->actingAs($this->operator)->post(route('tickets.store'), [
            'source' => 'manual', 'customer_email' => 'x@example.com', 'subject' => 'x',
            'queue_id' => $this->billing->id, 'priority' => 3, 'format' => 'text', 'body' => 'x',
        ])->assertSessionHasErrors('queue_id');
    }
}
