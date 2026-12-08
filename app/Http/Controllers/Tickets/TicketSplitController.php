<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Support\Audit;
use App\Tickets\TicketSplit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TicketSplitController extends Controller
{
    /**
     * Moves one message of the ticket into a new ticket and opens it.
     */
    public function store(Request $request, Ticket $ticket, TicketArticle $article, TicketSplit $split): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $new = $split->split($ticket, $article, $request->user());
        app(Audit::class)->record('ticket.split', $ticket, ['into' => $new->number, 'article' => $article->id]);

        return redirect()->route('tickets.show', $new)->with('status', __('tickets.split.done', ['source' => $ticket->number, 'number' => $new->number]));
    }
}
