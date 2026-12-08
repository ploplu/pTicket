<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\Ticket;
use App\Models\TicketType;

class SplitTest extends TicketTestCase
{
    public function test_a_message_is_split_off_into_a_new_ticket(): void
    {
        $incident = TicketType::where('slug', 'incident')->sole();
        $ticket = $this->ticket(['subject' => 'Printer broken', 'priority' => 2, 'type_id' => $incident->id], TicketState::Open);
        $this->inbound($ticket, ['body_text' => 'The printer is broken.']);
        $other = $this->inbound($ticket, ['subject' => 'RE: Printer broken [#'.$ticket->number.'] – also the scanner', 'body_text' => 'And the scanner does not scan.']);
        $other->attachments()->create(['filename' => 'scan.jpg', 'mime' => 'image/jpeg', 'size' => 10, 'path' => 'attachments/x/scan.jpg']);

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertSee(route('tickets.split', [$ticket, $other]), false);
        $this->post(route('tickets.split', [$ticket, $other]))->assertSessionHasNoErrors();

        $new = Ticket::whereKeyNot($ticket->id)->latest('id')->sole();
        $this->assertSame('Printer broken – also the scanner', $new->subject);
        $this->assertSame([$this->customer->id, $this->general->id, 2, $incident->id, TicketState::New], [$new->customer_id, $new->queue_id, $new->priority, $new->type_id, $new->state()]);
        $this->assertSame(['And the scanner does not scan.'], $new->articles()->pluck('body_text')->all());
        $this->assertSame('scan.jpg', $new->articles()->first()->attachments()->value('filename'));
        $this->assertSame(['The printer is broken.'], $ticket->articles()->pluck('body_text')->all());
        $this->assertSame([$new->id], $ticket->related()->pluck('tickets.id')->all());
        $this->assertContains('split_to', $ticket->fresh()->history->pluck('action')->all());
        $this->assertContains('split_from', $new->history->pluck('action')->all());
    }

    public function test_the_only_message_and_foreign_messages_cannot_be_split(): void
    {
        $ticket = $this->ticket();
        $only = $this->inbound($ticket);
        $foreign = $this->ticket(['queue_id' => $this->billing->id]);
        $foreignArticle = $this->inbound($foreign);
        $this->inbound($foreign);

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertDontSee(route('tickets.split', [$ticket, $only]), false);
        $this->post(route('tickets.split', [$ticket, $only]))->assertSessionHasErrors('split');
        $this->post(route('tickets.split', [$ticket, $foreignArticle]))->assertNotFound(); // not this ticket's message
        $this->post(route('tickets.split', [$foreign, $foreignArticle]))->assertForbidden();
        $this->assertSame(2, Ticket::count()); // nothing new
    }
}
