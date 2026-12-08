<?php

namespace App\Listeners;

use App\Enums\UserClassification;
use App\Events\TicketCreated;
use App\Tickets\TicketService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Answers the customer of a new ticket with the queue's auto-reply template
 * (queue setting "auto_reply_template_id"). Only for tickets the customer
 * wrote themselves (mail and web form), never to automatic mail or
 * non-human senders, and at most a few times per hour per address, so two
 * auto-responders can never keep each other busy.
 */
class SendCustomerAutoReply
{
    public const SOURCES = ['email', 'web'];

    public const PER_HOUR = 3;

    public function __construct(private readonly TicketService $tickets) {}

    public function handle(TicketCreated $event): void
    {
        $ticket = $event->ticket;
        $template = $ticket->queue?->autoReplyTemplate;
        $customer = $ticket->customer;

        if (! $template || ! $customer || $event->autoSubmitted || ! in_array($ticket->source, self::SOURCES, true)) {
            return;
        }

        if ($customer->isStaff() || ($customer->classification && $customer->classification !== UserClassification::Human)) {
            return;
        }

        $key = 'auto-reply:'.sha1(strtolower($customer->email));
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            Log::info('Customer auto-reply skipped: too many for this address in the last hour.', ['ticket' => $ticket->id]);

            return;
        }

        if ($this->tickets->autoReply($ticket, $template, $event->article)) {
            RateLimiter::hit($key, 3600);
        } else {
            Log::warning('Customer auto-reply not sent: the queue has no mail account to send from.', ['ticket' => $ticket->id]);
        }
    }
}
