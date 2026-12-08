<?php

namespace App\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links between related tickets. A link is stored in both directions and
 * recorded in the history of both tickets. Callers check that the user may
 * change the first ticket; the other one must be visible to them.
 */
class TicketLinks
{
    public function link(Ticket $ticket, string $number, User $by): Ticket
    {
        $other = Ticket::findByNumber(trim(ltrim(trim($number), '#')));

        if (! $other || ! $by->can('view', $other)) {
            throw ValidationException::withMessages(['related' => __('tickets.related_not_found', ['number' => $number])]);
        }
        if ($other->is($ticket)) {
            throw ValidationException::withMessages(['related' => __('tickets.related_self')]);
        }

        DB::transaction(function () use ($ticket, $other, $by) {
            $pivot = ['created_by' => $by->id, 'created_at' => now()];
            $ticket->related()->syncWithoutDetaching([$other->id => $pivot]);
            $other->related()->syncWithoutDetaching([$ticket->id => $pivot]);

            foreach ([[$ticket, $other], [$other, $ticket]] as [$one, $two]) {
                $one->startHistory();
                $one->recordHistory('link_added', 'related', null, $two->number, $by);
            }
        });

        return $other;
    }

    public function unlink(Ticket $ticket, Ticket $other, User $by): void
    {
        DB::transaction(function () use ($ticket, $other, $by) {
            if ($ticket->related()->detach($other->id) + $other->related()->detach($ticket->id) === 0) {
                return;
            }

            foreach ([[$ticket, $other], [$other, $ticket]] as [$one, $two]) {
                $one->recordHistory('link_removed', 'related', $two->number, null, $by);
            }
        });
    }
}
