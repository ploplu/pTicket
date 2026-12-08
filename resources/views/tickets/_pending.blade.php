{{-- "Until …" next to the status of a paused ticket with a pending date; red once the date has passed. --}}
@if ($ticket->pending_until && $ticket->status?->state === \App\Enums\TicketState::Paused)
    <span @class(['pending-until small', 'pending-due' => $ticket->pending_until->isPast()]) title="{{ __('tickets.pending.actions.'.($ticket->status->pending_action ?? 'none')) }}">⏰ {{ __('tickets.pending.short', ['time' => \App\Support\LocalTime::format($ticket->pending_until, 'd.m. H:i')]) }}</span>
@endif
