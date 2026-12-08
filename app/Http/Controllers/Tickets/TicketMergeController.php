<?php

namespace App\Http\Controllers\Tickets;

use App\Enums\TicketState;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Support\Audit;
use App\Tickets\TicketMerge;
use App\Tickets\TicketSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TicketMergeController extends Controller
{
    /**
     * Merges this ticket into the one with the given number.
     */
    public function store(Request $request, Ticket $ticket, TicketMerge $merge): RedirectResponse
    {
        $this->authorize('update', $ticket);
        $data = $request->validate(['target' => ['required', 'string', 'max:60']]);

        $target = Ticket::findByNumber(trim(ltrim(trim($data['target']), '#')));
        if (! $target || ! $request->user()->can('update', $target)) {
            throw ValidationException::withMessages(['merge' => __('tickets.related_not_found', ['number' => $data['target']])]);
        }

        $merge->merge($ticket, $target, $request->user());
        app(Audit::class)->record('ticket.merged', $ticket, ['into' => $target->number]);

        return redirect()->route('tickets.show', $target)->with('status', __('tickets.merge.done', ['source' => $ticket->number, 'target' => $target->number]));
    }

    /**
     * Autocomplete for the merge target: only tickets it can be merged into,
     * so not this one, deleted ones or ones that were merged themselves.
     */
    public function suggest(Request $request, Ticket $ticket, TicketSuggestions $suggestions): JsonResponse
    {
        $this->authorize('update', $ticket);

        return response()->json($suggestions->search($request->user(), (string) $request->query('q', ''),
            fn ($q) => $q->whereKeyNot($ticket->id)
                ->whereNull('merged_into_id')
                ->whereHas('status', fn ($s) => $s->where('state', '!=', TicketState::Deleted))));
    }
}
