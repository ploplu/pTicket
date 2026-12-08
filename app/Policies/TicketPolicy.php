<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\User;

/**
 * Staff handle tickets in the queues they can access, as far as their role's
 * ticket:* permissions allow. Customers see their own tickets (portal:*), and
 * their organization's when it shares tickets.
 */
class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff() && $user->hasPermission('ticket:read');
    }

    public function view(User $user, Ticket $ticket): bool
    {
        if ($user->isStaff()) {
            return $user->hasPermission('ticket:read') && $user->canAccessQueue($ticket->queue_id);
        }

        if (! $user->hasPermission('portal:read')) {
            return false;
        }

        return $ticket->customer_id === $user->id || $this->sameSharedOrganization($user, $ticket);
    }

    /**
     * Customers of an organization that shares tickets see their colleagues' tickets.
     */
    private function sameSharedOrganization(User $user, Ticket $ticket): bool
    {
        if (! $user->organization_id || ! $user->organization?->shared) {
            return false;
        }

        return $ticket->customer?->organization_id === $user->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->isStaff() && $user->hasPermission('ticket:create');
    }

    public function update(User $user, Ticket $ticket): bool
    {
        return $user->isStaff() && $user->hasPermission('ticket:write') && $user->canAccessQueue($ticket->queue_id);
    }

    /**
     * Customers may answer their own tickets (through the portal).
     */
    public function reply(User $user, Ticket $ticket): bool
    {
        if ($user->isStaff()) {
            return $this->update($user, $ticket);
        }

        return $this->view($user, $ticket) && $user->hasPermission('portal:reply');
    }

    public function delete(User $user, Ticket $ticket): bool
    {
        return $user->isStaff() && $user->hasPermission('ticket:delete') && $user->canAccessQueue($ticket->queue_id);
    }

    public function export(User $user): bool
    {
        return $this->viewAny($user) && $user->hasPermission('ticket:export');
    }
}
