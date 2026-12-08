<?php

namespace App\Listeners;

use App\Events\MailReceived;
use App\Events\PendingReached;
use App\Tickets\AgentNotifier;

/**
 * Agent notifications for things that happen without an agent:
 * a customer's mail on an existing ticket, and a pending reminder that is due.
 * (Both handle* methods are picked up by Laravel's listener discovery.)
 */
class NotifyAgents
{
    public function __construct(private readonly AgentNotifier $notifier) {}

    public function handleMailReceived(MailReceived $event): void
    {
        // New tickets have the queue alerts; automatic mail is not worth a notification.
        if ($event->isNewTicket || $event->autoSubmitted) {
            return;
        }

        $this->notifier->customerReplied($event->ticket, $event->article);
    }

    public function handlePendingReached(PendingReached $event): void
    {
        $this->notifier->pendingReached($event->ticket);
    }
}
