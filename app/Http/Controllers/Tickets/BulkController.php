<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Models\Ticket;
use App\Tickets\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Applies several properties to many tickets at once. Tickets the user may
 * not change, or where a change is not allowed, are skipped and counted.
 */
class BulkController extends Controller
{
    public function __invoke(Request $request, TicketService $tickets): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['integer'],
            'status_id' => ['nullable', 'integer', 'exists:ticket_statuses,id'],
            'owner_id' => ['nullable', 'string', 'max:20'],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'priority' => ['nullable', 'integer', 'between:1,5'],
            'field_id' => ['nullable', 'integer', 'exists:custom_fields,id'],
            'field_value' => ['nullable', 'string', 'max:10000'],
            'add_tags' => ['nullable', 'string', 'max:2000'],
            'remove_tags' => ['nullable', 'string', 'max:2000'],
        ], ['ids.required' => __('tickets.bulk_none')]);

        $changes = array_filter([
            'status_id' => $data['status_id'] ?? null,
            'queue_id' => $data['queue_id'] ?? null,
            'priority' => $data['priority'] ?? null,
            'add_tags' => Tag::parse($data['add_tags'] ?? null),
            'remove_tags' => Tag::parse($data['remove_tags'] ?? null),
        ]);

        if (($data['owner_id'] ?? '') !== '') {
            $changes['owner_id'] = $data['owner_id'] === 'none' ? null : (int) $data['owner_id'];
        }

        if (! empty($data['field_id'])) {
            $changes['fields'] = [$data['field_id'] => $data['field_value'] ?? null];
        }

        $user = $request->user();
        $updated = 0;
        $skipped = 0;

        foreach (Ticket::query()->visibleTo($user)->whereIn('id', $data['ids'])->with('status')->get() as $ticket) {
            if (! $user->can('update', $ticket)) {
                $skipped++;

                continue;
            }

            try {
                $tickets->update($ticket, $changes, $user);
                $updated++;
            } catch (ValidationException) {
                $skipped++;
            }
        }

        $skipped += count($data['ids']) - $updated - $skipped;

        $response = back()->with('status', __('tickets.bulk_done', ['count' => $updated]));

        return $skipped ? $response->withErrors(['bulk' => __('tickets.bulk_skipped', ['count' => $skipped])]) : $response;
    }
}
