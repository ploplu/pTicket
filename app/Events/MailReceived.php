<?php

namespace App\Events;

use App\Mail\Inbound\PrefilterDecision;
use App\Models\Ticket;
use App\Models\TicketArticle;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired after an inbound mail has been stored, as a new ticket or a reply.
 */
class MailReceived
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly TicketArticle $article,
        public readonly PrefilterDecision $decision,
        public readonly bool $isNewTicket,
        public readonly bool $autoSubmitted,
    ) {}
}
