<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\Sla;
use App\Models\TicketStatus;
use App\Models\User;
use App\Tickets\SlaClock;
use App\Tickets\TicketColumns;

class SlaTest extends TicketTestCase
{
    private Sla $gold;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfHour());
        $this->gold = Sla::create(['name' => 'Gold', 'first_response_hours' => 4, 'update_hours' => 8, 'solution_hours' => 24, 'comment' => 'Contract 2026-17']);
        $this->general->update(['sla_id' => $this->gold->id]);
    }

    /** @return array<string, array{state: string, minutes: int}> */
    private function clocks($ticket): array
    {
        return collect(SlaClock::for($ticket->fresh(['sla', 'status'])))->keyBy('metric')->map(fn ($c) => ['state' => $c['state'], 'minutes' => $c['minutes']])->all();
    }

    public function test_tickets_get_the_queue_sla_and_follow_it_when_moved(): void
    {
        $ticket = $this->ticket();
        $this->assertSame($this->gold->id, $ticket->sla_id);

        $silver = Sla::create(['name' => 'Silver', 'solution_hours' => 72]);
        $this->billing->update(['sla_id' => $silver->id]);
        $ticket->update(['queue_id' => $this->billing->id]);
        $this->assertSame($silver->id, $ticket->fresh()->sla_id);

        // Chosen by hand: stays when the ticket moves, and is recorded.
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->patch(route('tickets.update', $ticket), ['sla' => (string) $this->gold->id])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('tickets.update', $ticket), ['queue_id' => $this->general->id]);
        $ticket->refresh();
        $this->assertSame($this->gold->id, $ticket->sla_id);
        $this->assertTrue($ticket->sla_manual);
        $this->assertSame(['Silver', 'Gold'], [$ticket->history->firstWhere('action', 'sla_changed')->old_value, $ticket->history->firstWhere('action', 'sla_changed')->new_value]);

        // "No SLA", then back to following the queue.
        $this->actingAs($admin)->patch(route('tickets.update', $ticket), ['sla' => 'none']);
        $this->assertNull($ticket->fresh()->sla_id);
        $this->actingAs($admin)->patch(route('tickets.update', $ticket), ['sla' => 'queue']);
        $this->assertSame($this->gold->id, $ticket->fresh()->sla_id);
        $this->assertFalse($ticket->fresh()->sla_manual);
        $this->actingAs($admin)->patch(route('tickets.update', $ticket), ['sla' => '1; drop'])->assertSessionHasErrors('sla');
    }

    public function test_the_clocks_run_warn_and_go_overdue(): void
    {
        $ticket = $this->ticket();

        $this->assertSame(['first_response' => ['state' => 'running', 'minutes' => 240], 'solution' => ['state' => 'running', 'minutes' => 1440]], $this->clocks($ticket));

        $this->travel(210)->minutes();
        $this->assertSame('warning', $this->clocks($ticket)['first_response']['state']);

        $this->travel(1)->hours();
        $this->assertSame(['state' => 'overdue', 'minutes' => -30], $this->clocks($ticket)['first_response']);

        // The answer: first response missed by 30 min; now the update clock runs.
        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'On it.']);
        $clocks = $this->clocks($ticket);
        $this->assertSame(['state' => 'missed', 'minutes' => 30], $clocks['first_response']);
        $this->assertSame(['state' => 'running', 'minutes' => 480], $clocks['update']);

        // The list shows the most urgent clock.
        app(TicketColumns::class)->save(['number', 'sla']);
        $this->get(route('tickets.index'))->assertSee('sla-badge sla-running', false)->assertSee(__('tickets.sla.left', ['time' => '8 h']));
    }

    public function test_paused_time_does_not_count(): void
    {
        $ticket = $this->ticket([], TicketState::Open);
        $paused = TicketStatus::forState(TicketState::Paused);
        $open = TicketStatus::forState(TicketState::Open);

        $this->travel(2)->hours();
        $ticket->transitionTo($paused);
        $this->travel(10)->hours();

        $clocks = $this->clocks($ticket);
        $this->assertSame(['state' => 'paused', 'minutes' => 120], $clocks['first_response']); // frozen at 2 h left
        $this->assertArrayNotHasKey('update', $clocks); // only measured while open

        $ticket->fresh()->transitionTo($open);
        $ticket->refresh();
        $this->assertCount(1, $ticket->sla_pauses); // the pause, kept as a time range
        $clocks = $this->clocks($ticket);
        $this->assertSame(['state' => 'running', 'minutes' => 120], $clocks['first_response']);
        $this->assertSame(['state' => 'running', 'minutes' => 480], $clocks['update']); // a pause ends: full update time again
        $this->assertSame(['state' => 'running', 'minutes' => 1320], $clocks['solution']);

        // Closed in time: met.
        $ticket->transitionTo(TicketStatus::forState(TicketState::Closed));
        $this->assertSame(['state' => 'met', 'minutes' => 0], $this->clocks($ticket)['solution']);
    }

    public function test_ticket_page_shows_the_clocks_and_admins_manage_slas(): void
    {
        $ticket = $this->ticket();
        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('⏱ Gold')->assertSee('Contract 2026-17')
            ->assertSee(__('tickets.sla.metrics.first_response'))->assertSee(__('tickets.sla.from_queue', ['name' => 'Gold']));

        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($this->operator)->get(route('admin.slas.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.slas.index'))->assertOk()->assertSee('Gold')->assertSee('General');

        $this->actingAs($admin)->post(route('admin.slas.store'), ['name' => 'Bronze', 'first_response_hours' => '1.5', 'active' => '1'])
            ->assertSessionHasErrors('first_response_hours'); // whole hours only
        $this->actingAs($admin)->post(route('admin.slas.store'), ['name' => 'Bronze', 'solution_hours' => '120', 'comment' => 'Best effort', 'active' => '1'])
            ->assertSessionHasNoErrors();
        $bronze = Sla::where('name', 'Bronze')->sole();
        $this->assertSame([null, null, 120], [$bronze->first_response_hours, $bronze->update_hours, $bronze->solution_hours]);

        // A new queue SLA reaches the unsolved tickets that follow the queue.
        $closed = $this->ticket([], TicketState::Closed);
        $this->actingAs($admin)->put(route('admin.queues.update', $this->general), ['name' => 'General', 'position' => '0', 'sla_id' => (string) $bronze->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($bronze->id, $ticket->fresh()->sla_id);
        $this->assertSame($this->gold->id, $closed->fresh()->sla_id);

        // Deleting an SLA leaves tickets without one.
        $this->actingAs($admin)->delete(route('admin.slas.destroy', $bronze))->assertSessionHasNoErrors();
        $this->assertNull($ticket->fresh()->sla_id);
        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertOk()->assertDontSee('sla-panel', false);
    }
}
