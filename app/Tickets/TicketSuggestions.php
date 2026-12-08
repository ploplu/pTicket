<?php

namespace App\Tickets;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Autocomplete for fields that take a ticket number (related ticket, merge
 * target): up to 10 tickets the user can see whose number or subject
 * contains the typed text. Fewer than 3 characters give no results.
 */
class TicketSuggestions
{
    public const MIN_LENGTH = 3;

    /**
     * @param  (callable(Builder): mixed)|null  $narrow  extra conditions for the field
     * @return list<array{number: string, subject: string, status: ?string}>
     */
    public function search(User $user, string $text, ?callable $narrow = null): array
    {
        $term = trim(ltrim(trim($text), '#'));
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }

        // "!" as the LIKE escape character works the same on SQLite and MySQL.
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($term, 0, 60)).'%';

        $query = Ticket::query()
            ->visibleTo($user)
            ->where(fn ($q) => $q->whereRaw("number like ? escape '!'", [$like])->orWhereRaw("subject like ? escape '!'", [$like]));
        if ($narrow) {
            $narrow($query);
        }

        return $query->with('status')->orderByDesc('id')->limit(10)->get()
            ->map(fn (Ticket $t) => ['number' => $t->number, 'subject' => $t->subject, 'status' => $t->status?->name])
            ->values()->all();
    }
}
