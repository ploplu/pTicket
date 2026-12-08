<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Macro;
use App\Models\Ticket;
use App\Tickets\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Runs a macro on one ticket, or on the tickets selected in the list.
 */
class MacroController extends Controller
{
    public function apply(Request $request, Ticket $ticket, Macro $macro, TicketService $tickets): RedirectResponse
    {
        $this->authorize('update', $ticket);
        abort_unless($macro->active, 404);

        $tickets->applyMacro($ticket, $macro, $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', __('tickets.macros.applied', ['name' => $macro->name]));
    }

    public function bulk(Request $request, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'macro_id' => ['required', 'integer'],
        ], ['ids.required' => __('tickets.bulk_none')]);

        $macro = Macro::where('active', true)->findOrFail($data['macro_id']);
        $user = $request->user();
        $updated = 0;

        foreach (Ticket::query()->visibleTo($user)->whereIn('id', $data['ids'])->with('status')->get() as $ticket) {
            if (! $user->can('update', $ticket)) {
                continue;
            }
            try {
                $tickets->applyMacro($ticket, $macro, $user);
                $updated++;
            } catch (ValidationException) {
                // skipped below
            }
        }

        $skipped = count($data['ids']) - $updated;
        $response = back()->with('status', __('tickets.macros.applied_many', ['name' => $macro->name, 'count' => $updated]));

        return $skipped ? $response->withErrors(['bulk' => __('tickets.bulk_skipped', ['count' => $skipped])]) : $response;
    }
}
