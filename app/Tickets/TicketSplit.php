<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\TicketNumbers;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Splits one message (with its attachments) off into a new ticket: same
 * customer, queue, priority and type, the message's subject, status new.
 * Both tickets are linked as related and record the split in their history.
 * Nobody is mailed: no auto-reply and no new-ticket alert.
 */
class TicketSplit
{
    public function __construct(
        private readonly TicketNumbers $numbers,
        private readonly TicketLinks $links,
    ) {}

    public function split(Ticket $ticket, TicketArticle $article, User $by): Ticket
    {
        if ($article->ticket_id !== $ticket->id) {
            throw ValidationException::withMessages(['split' => __('tickets.split.not_here')]);
        }
        if ($ticket->articles()->count() < 2) {
            throw ValidationException::withMessages(['split' => __('tickets.split.only_one')]);
        }

        return DB::transaction(function () use ($ticket, $article, $by) {
            $subject = trim(preg_replace('/^((re|aw|fw|fwd|wg)\s*:\s*)+/i', '', (string) $article->subject)) ?: $ticket->subject;
            // Drop the old ticket's [#number] tag from the subject.
            $subject = trim(preg_replace('/\s+/u', ' ', str_replace($this->numbers->tag($ticket->number), '', $subject))) ?: $ticket->subject;

            $new = Ticket::create([
                ...$this->numbers->assign(),
                'subject' => mb_substr($subject, 0, 250),
                'queue_id' => $ticket->queue_id,
                'status_id' => TicketStatus::forState(TicketState::New)->id,
                'type_id' => $ticket->type_id,
                'customer_id' => $ticket->customer_id,
                'mail_account_id' => $ticket->mail_account_id,
                'priority' => $ticket->priority,
                'source' => $ticket->source,
                'last_activity_at' => now(),
            ]);

            $article->forceFill(['ticket_id' => $new->id])->save();

            $ticket->startHistory();
            $ticket->recordHistory('split_to', 'split', null, $new->number, $by);
            $new->startHistory();
            $new->recordHistory('split_from', 'split', null, $ticket->number, $by);
            $this->links->link($ticket, $new->number, $by);
            $ticket->forceFill(['last_activity_at' => now()])->save();

            return $new;
        });
    }
}
