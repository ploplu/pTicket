<?php

namespace App\Tickets;

use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\User;
use App\Notifications\AgentNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells agents about tickets they care about: the owner and the followers.
 * Nobody is told about their own actions, and only active staff who can see
 * the ticket are told at all. A failing mail never breaks the action.
 */
class AgentNotifier
{
    public function assigned(Ticket $ticket, User $owner, ?User $by): void
    {
        if ($by?->is($owner)) {
            return;
        }

        $this->send(collect([$owner]), new AgentNotice('assigned', $ticket, $by?->name));
    }

    public function customerReplied(Ticket $ticket, TicketArticle $article): void
    {
        $this->send($this->interested($ticket), new AgentNotice('reply', $ticket, $ticket->customer?->name ?? $article->from, $article->body_text));
    }

    /**
     * @param  list<int>  $mentionedIds  colleagues named in the note (they follow the ticket from now on)
     */
    public function noteAdded(Ticket $ticket, TicketArticle $article, User $by, array $mentionedIds = []): void
    {
        $mentioned = $this->staffWhoCanSee($ticket, User::whereKey($mentionedIds)->get())->reject(fn (User $u) => $u->is($by));

        foreach ($mentioned as $user) {
            $ticket->followers()->syncWithoutDetaching([$user->id => ['created_at' => now()]]);
        }

        $this->send($mentioned, new AgentNotice('mention', $ticket, $by->name, $article->body_text));
        $this->send($this->interested($ticket)->reject(fn (User $u) => $u->is($by) || $mentioned->contains($u)), new AgentNotice('note', $ticket, $by->name, $article->body_text));
    }

    public function pendingReached(Ticket $ticket): void
    {
        $recipients = $ticket->owner ? collect([$ticket->owner]) : $this->interested($ticket);

        $this->send($recipients, new AgentNotice('pending', $ticket));
    }

    /**
     * The owner and the followers.
     *
     * @return Collection<int, User>
     */
    private function interested(Ticket $ticket): Collection
    {
        return $ticket->followers()->get()->push(...array_filter([$ticket->owner]))->unique('id')->values();
    }

    /**
     * @param  Collection<int, User>  $users
     * @return Collection<int, User>
     */
    private function staffWhoCanSee(Ticket $ticket, Collection $users): Collection
    {
        return $users->filter(fn (User $u) => $u->isStaff() && $u->is_active && $u->can('view', $ticket))->values();
    }

    /**
     * @param  Collection<int, User>  $users
     */
    private function send(Collection $users, AgentNotice $notice): void
    {
        foreach ($this->staffWhoCanSee($notice->ticket, $users) as $user) {
            try {
                $user->notify($notice);
            } catch (Throwable $e) {
                Log::warning('Agent notification failed.', ['user' => $user->id, 'kind' => $notice->kind, 'error' => $e->getMessage()]);
            }
        }
    }
}
