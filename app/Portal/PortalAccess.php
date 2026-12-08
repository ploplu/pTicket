<?php

namespace App\Portal;

use App\Enums\TicketState;
use App\Models\MagicLink;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Who may see a ticket in the customer portal: the signed-in customer who
 * owns it, or a visitor whose session was granted the ticket by a magic link.
 * Magic-link visitors are not signed in; the grant covers that ticket only.
 */
class PortalAccess
{
    private const SESSION_KEY = 'portal.grants';

    public function grant(Request $request, MagicLink $link): void
    {
        $this->grantTicket($request, $link->ticket_id, $link->user_id);
    }

    /**
     * Also used after a public-form request was confirmed from the sender's
     * mailbox: that proves the address just like a magic link does.
     */
    public function grantTicket(Request $request, int $ticketId, int $customerId): void
    {
        $grants = $request->session()->get(self::SESSION_KEY, []);
        $grants[$ticketId] = $customerId;

        $request->session()->put(self::SESSION_KEY, $grants);
    }

    public function canView(Request $request, Ticket $ticket): bool
    {
        if ($ticket->state() === TicketState::Deleted) {
            return false;
        }

        if ($request->user()?->can('view', $ticket)) {
            return true;
        }

        $grants = $request->session()->get(self::SESSION_KEY, []);

        // A magic link stands in for the ticket's customer, so their role still applies.
        return isset($grants[$ticket->id]) && $grants[$ticket->id] === $ticket->customer_id
            && (bool) $ticket->customer?->hasPermission('portal:read');
    }

    /**
     * The customer acting in the portal for this ticket.
     */
    public function customer(Request $request, Ticket $ticket): ?User
    {
        if (! $this->canView($request, $ticket) || $request->user()?->isStaff()) {
            return null;
        }

        // A signed-in customer answers as themselves (their own ticket, or a colleague's in a
        // shared organization); a magic-link visitor stands in for the ticket's customer.
        return $request->user()?->can('view', $ticket) ? $request->user() : $ticket->customer;
    }
}
