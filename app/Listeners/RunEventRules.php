<?php

namespace App\Listeners;

use App\Events\MailReceived;
use App\Events\Rules\EventRuleEngine;
use App\Events\TicketCreated;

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
}
