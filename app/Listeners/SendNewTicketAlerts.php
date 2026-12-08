<?php

namespace App\Listeners;

use App\Events\TicketCreated;
use App\Models\User;
use App\Notifications\NewTicketAlert;
use Illuminate\Support\Facades\Notification;

/**
 * Mails the members of every group mapped to the ticket's queue with alerts
 * switched on, when the queue has "alert on new ticket" enabled.
 */
class SendNewTicketAlerts
{
    public function handle(TicketCreated $event): void
    {
        $queue = $event->ticket->queue;

        if (! $queue || ! $queue->alert_on_new) {
            return;
        }

        $groupIds = $queue->groups()->wherePivot('receives_alerts', true)->pluck('groups.id');

        $recipients = User::query()
            ->whereIn('type', ['admin', 'operator'])
            ->where('is_active', true)
            ->whereHas('groups', fn ($q) => $q->whereIn('groups.id', $groupIds))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new NewTicketAlert($event->ticket));
        }
    }
}
