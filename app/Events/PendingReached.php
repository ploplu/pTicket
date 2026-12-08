<?php

namespace App\Events;

use App\Models\Ticket;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A ticket's pending reminder date was reached: it is open again and needs its owner.
 */
class PendingReached
{
    use Dispatchable;

    public function __construct(public readonly Ticket $ticket) {}
}
