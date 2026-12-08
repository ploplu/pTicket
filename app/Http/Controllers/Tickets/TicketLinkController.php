<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Tickets\TicketLinks;
use App\Tickets\TicketSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TicketLinkController extends Controller
{
    public function store(Request $request, Ticket $ticket, TicketLinks $links): RedirectResponse
    {
        $this->authorize('update', $ticket);
        $data = $request->validate(['related' => ['required', 'string', 'max:60']]);

        $other = $links->link($ticket, $data['related'], $request->user());

        return back()->with('status', __('tickets.related_added', ['number' => $other->number]));
    }

    /**
     * Autocomplete for the "related ticket" field: leaves out this ticket and
     * the ones already linked to it.
     */
    public function suggest(Request $request, Ticket $ticket, TicketSuggestions $suggestions): JsonResponse
    {
        $this->authorize('update', $ticket);
        $exclude = $ticket->related()->pluck('tickets.id')->push($ticket->id);

        return response()->json($suggestions->search($request->user(), (string) $request->query('q', ''),
            fn ($q) => $q->whereNotIn('id', $exclude)));
    }

    public function destroy(Request $request, Ticket $ticket, Ticket $related, TicketLinks $links): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $links->unlink($ticket, $related, $request->user());

        return back()->with('status', __('tickets.related_removed', ['number' => $related->number]));
    }
}
