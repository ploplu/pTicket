<?php

namespace App\Portal;

use App\Enums\TicketState;
use App\Models\MagicLink;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Str;

class MagicLinks
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * Creates a link for the ticket's customer and returns its URL.
     */
    public function create(Ticket $ticket, User $customer): string
    {
        $token = Str::random(48);

        MagicLink::create([
            'ticket_id' => $ticket->id,
            'user_id' => $customer->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(max(1, (int) $this->settings->get('magic_link_days', 30))),
        ]);

        return route('portal.magic', $token);
    }

    /**
     * The link for a token if it is still usable: not expired, the ticket is
     * not deleted and still belongs to the same, active customer.
     */
    public function resolve(string $token): ?MagicLink
    {
        if (strlen($token) !== 48) {
            return null;
        }

        $link = MagicLink::with(['ticket.status', 'user'])
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->first();

        if (! $link || ! $link->ticket || ! $link->user?->is_active
            || $link->ticket->customer_id !== $link->user_id
            || $link->ticket->state() === TicketState::Deleted) {
            return null;
        }

        $link->forceFill(['last_used_at' => now()])->save();

        return $link;
    }

    public static function prune(): int
    {
        return MagicLink::where('expires_at', '<', now())->delete();
    }
}
