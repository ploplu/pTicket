<?php

namespace App\Listeners;

use App\Events\MailReceived;
use App\Events\Rules\EventRuleEngine;
use App\Enums\TicketState;
use App\Events\TicketCreated;
use App\Events\TicketUpdated;

/**
 * Bridges domain events to the admin-defined event rules.
 * (Both handle* methods are picked up by Laravel's listener discovery.)
 */
class RunEventRules
{
    public function __construct(private readonly EventRuleEngine $engine) {}

    public function handleMailReceived(MailReceived $event): void
    {
        $this->engine->run('mail_received', $event->ticket, $event->article, $event->autoSubmitted);
    }

    public function handleTicketCreated(TicketCreated $event): void
    {
        $this->engine->run('ticket_created', $event->ticket, $event->article, $event->autoSubmitted);
    }

    /**
     * Moving a ticket to the trash raises only "ticket_trashed", other changes "ticket_updated".
     * Rule actions change the ticket directly, not through TicketService::update(), so they never
     * raise these again: no loops.
     */
    public function handleTicketUpdated(TicketUpdated $event): void
    {
        $trashed = in_array('status', $event->changed, true) && $event->ticket->state() === TicketState::Deleted;

        $this->engine->run($trashed ? 'ticket_trashed' : 'ticket_updated', $event->ticket, null, false, ['changed' => $event->changed]);
    }
}
