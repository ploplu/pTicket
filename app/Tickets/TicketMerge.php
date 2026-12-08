<?php

namespace App\Tickets;

use App\Enums\TicketState;
use App\Models\CustomFieldValue;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Merges one ticket into another: its mails, notes and attachments move to
 * the target (they keep their dates, so the timeline stays in order), as do
 * its tags, related tickets and the custom field values the target lacks.
 * The source is closed and points to the target, so later mail to its number
 * or replies to its mails end up in the target. Callers check that the user
 * may change both tickets.
 */
class TicketMerge
{
    public function merge(Ticket $source, Ticket $target, User $by): void
    {
        if ($source->is($target)) {
            throw ValidationException::withMessages(['merge' => __('tickets.merge.self')]);
        }
        if ($source->merged_into_id) {
            throw ValidationException::withMessages(['merge' => __('tickets.merge.already')]);
        }
        foreach ([$source, $target] as $ticket) {
            if ($ticket->state() === TicketState::Deleted) {
                throw ValidationException::withMessages(['merge' => __('tickets.merge.deleted', ['number' => $ticket->number])]);
            }
        }

        DB::transaction(function () use ($source, $target, $by) {
            $moved = $source->articles()->update(['ticket_id' => $target->id]);

            // Tags and related tickets add up; the two tickets are no longer "related" to each other.
            $target->changeTags($source->tags()->pluck('name')->all(), [], null, $by);
            foreach ($source->related()->pluck('tickets.id') as $relatedId) {
                if ($relatedId !== $target->id) {
                    $target->related()->syncWithoutDetaching([$relatedId => ['created_by' => $by->id, 'created_at' => now()]]);
                    DB::table('ticket_links')->updateOrInsert(['ticket_id' => $relatedId, 'related_ticket_id' => $target->id], ['created_by' => $by->id, 'created_at' => now()]);
                }
            }
            DB::table('ticket_links')->where('ticket_id', $source->id)->orWhere('related_ticket_id', $source->id)->delete();

            // Field values the target does not have yet.
            $have = $target->fieldValues()->pluck('custom_field_id')->all();
            CustomFieldValue::where('ticket_id', $source->id)->whereNotIn('custom_field_id', $have)->update(['ticket_id' => $target->id]);

            $target->forceFill([
                'first_response_at' => collect([$target->first_response_at, $source->first_response_at])->filter()->min(),
                'last_activity_at' => now(),
            ])->save();
            $target->startHistory();
            $target->recordHistory('merged_from', 'merge', null, $source->number.' ('.trans_choice('tickets.merge.articles', $moved, ['count' => $moved]).')', $by);

            $source->forceFill(['merged_into_id' => $target->id])->save();
            $source->startHistory();
            $source->recordHistory('merged_into', 'merge', null, $target->number, $by);
            if ($source->state() !== TicketState::Closed) {
                $source->transitionTo(TicketStatus::forState(TicketState::Closed), $by);
            }
        });
    }
}
