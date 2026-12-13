<?php

namespace App\Events;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once per change made by staff or the API (TicketService::update),
 * with what changed: status, queue, owner, type, sla, priority, field, tags,
 * pending. Changes made by event rules or the pre-filter do not fire it.
 */
class TicketUpdated
{
    use Dispatchable;

    /**
     * @param  list<string>  $changed
     */
    public function __construct(
        public readonly Ticket $ticket,
        public readonly array $changed,
        public readonly ?User $by = null,
    ) {}
}
