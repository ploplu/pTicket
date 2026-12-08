<?php

namespace App\Events;

use App\Models\Ticket;
use App\Models\TicketArticle;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired for every new ticket that is not trashed on arrival.
 */
class TicketCreated
{
    use Dispatchable;

    public function __construct(
        public readonly Ticket $ticket,
        public readonly ?TicketArticle $article = null,
        public readonly bool $autoSubmitted = false,
    ) {}
}
