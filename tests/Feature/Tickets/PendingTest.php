<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Events\PendingReached;
use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MessageParser;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Support\Facades\Event;

class PendingTest extends TicketTestCase
{
    private function statusBySlug(string $slug): TicketStatus
    {
        return TicketStatus::where('slug', $slug)->sole();
    }

    public function test_reminder_reopens_the_ticket_at_the_pending_date(): void
    {
        Event::fake([PendingReached::class]);
        $this->travelTo(now()->startOfHour());
        $ticket = $this->ticket([], TicketState::Open);
        $until = LocalTime::now()->addDays(2)->setTime(9, 0);

        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['status_id' => $this->statusBySlug('paused')->id, 'pending_until' => $until->format('Y-m-d\TH:i')])
            ->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(TicketState::Paused, $ticket->state());
        $this->assertTrue($ticket->pending_until->equalTo($until));
        $this->get(route('tickets.show', $ticket))->assertSee('⏰ '.__('tickets.pending.short', ['time' => $until->format('d.m. H:i')]));

        $this->artisan('ticket:time-events');
        $this->assertSame(TicketState::Paused, $ticket->fresh()->state());

        $this->travelTo($until->addMinute());
        $this->artisan('ticket:time-events');
        $ticket->refresh();
        $this->assertSame(TicketState::Open, $ticket->state());
        $this->assertNull($ticket->pending_until);
        $this->assertContains('pending_reached', $ticket->history->pluck('action')->all());
        Event::assertDispatched(PendingReached::class, fn ($e) => $e->ticket->is($ticket));
    }

    public function test_auto_close_and_default_date(): void
    {
        $this->travelTo(now()->startOfHour());
        $ticket = $this->ticket([], TicketState::Open);

        // Without a date (e.g. from the reply form): tomorrow, same time.
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['status_id' => $this->statusBySlug('pending_close')->id])->assertSessionHasNoErrors();
        $this->assertTrue($ticket->fresh()->pending_until->equalTo(now()->addDay()));

        $this->travel(25)->hours();
        $this->artisan('ticket:time-events');
        $this->assertSame(TicketState::Closed, $ticket->fresh()->state());
    }

    public function test_a_customer_answer_wakes_the_ticket_and_dates_must_be_future(): void
    {
        $ticket = $this->ticket([], TicketState::Open);
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['status_id' => $this->statusBySlug('paused')->id, 'pending_until' => now()->subHour()->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('pending_until');

        $this->patch(route('tickets.update', $ticket), ['status_id' => $this->statusBySlug('paused')->id]);
        $raw = "From: carl@customer.example\r\nTo: inbox@helpdesk.example\r\nSubject: Re: [#{$ticket->number}]\r\nMessage-ID: <wake@customer.example>\r\n\r\nHere is the info.";
        app(InboundProcessor::class)->process($this->inbox, app(MessageParser::class)->fromRaw($raw));

        $ticket->refresh();
        $this->assertSame(TicketState::Open, $ticket->state());
        $this->assertNull($ticket->pending_until);
    }

    public function test_admins_choose_what_a_paused_status_does(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->post(route('admin.statuses.store'), ['name' => 'Waiting', 'state' => 'paused', 'color' => '#999999', 'position' => '5', 'active' => '1', 'pending_action' => 'close'])
            ->assertSessionHasNoErrors();
        $this->assertSame('close', TicketStatus::where('name', 'Waiting')->value('pending_action'));

        // Only paused statuses have one.
        $this->actingAs($admin)->post(route('admin.statuses.store'), ['name' => 'Busy', 'state' => 'open', 'color' => '#999999', 'position' => '6', 'active' => '1', 'pending_action' => 'close']);
        $this->assertNull(TicketStatus::where('name', 'Busy')->value('pending_action'));
    }
}
