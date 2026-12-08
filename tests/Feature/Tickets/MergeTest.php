<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Mail\Inbound\InboundProcessor;
use App\Mail\Inbound\MessageParser;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Ticket;
use App\Portal\MagicLinks;

class MergeTest extends TicketTestCase
{
    public function test_a_ticket_is_merged_into_another(): void
    {
        $target = $this->ticket(['subject' => 'Printer broken']);
        $this->inbound($target, ['body_text' => 'First mail'])->forceFill(['created_at' => now()->subHours(3)])->save();
        $source = $this->ticket(['subject' => 'Printer still broken']);
        $this->inbound($source, ['body_text' => 'Second mail', 'message_id' => 'second@customer.example'])->forceFill(['created_at' => now()->subHour()])->save();
        $source->changeTags(['urgent']);
        $field = CustomField::create(['key' => 'serial', 'label' => 'Serial']);
        CustomFieldValue::create(['ticket_id' => $source->id, 'custom_field_id' => $field->id, 'value' => 'SN-1']);
        $other = $this->ticket(['subject' => 'Toner']);
        $source->related()->attach($other->id);
        $other->related()->attach($source->id);

        $this->actingAs($this->operator)->post(route('tickets.merge', $source), ['target' => $target->number])
            ->assertRedirect(route('tickets.show', $target))->assertSessionHasNoErrors();

        $source->refresh();
        $target->refresh();
        $this->assertSame($target->id, $source->merged_into_id);
        $this->assertSame(TicketState::Closed, $source->state());
        $this->assertSame(0, $source->articles()->count());
        $this->assertSame(['First mail', 'Second mail'], $target->articles()->orderBy('created_at')->pluck('body_text')->all());
        $this->assertSame(['urgent'], $target->tags->pluck('slug')->all());
        $this->assertSame('SN-1', $target->fieldValues()->value('value'));
        $this->assertSame([$other->id], $target->related()->pluck('tickets.id')->all());
        $this->assertSame([$target->id], $other->related()->pluck('tickets.id')->all());
        $this->assertSame('merged_from', $target->history->last()->action);
        $this->assertContains('merged_into', $source->history->pluck('action')->all());

        // Both pages say what happened.
        $this->get(route('tickets.show', $target))->assertSee('Second mail')->assertSee(__('tickets.history_actions.merged_from.label'));
        $this->get(route('tickets.show', $source))->assertSee(__('tickets.merge.banner'))->assertSee(route('tickets.show', $target), false)
            ->assertDontSee(__('tickets.merge.button'));

        // Mail to the old number, or replying to a moved mail, lands in the target.
        $this->assertTrue(Ticket::findByNumber($source->number)->is($target));
        $raw = "From: carl@customer.example\r\nTo: inbox@helpdesk.example\r\nSubject: Re: Printer [#{$source->number}]\r\nMessage-ID: <third@customer.example>\r\nIn-Reply-To: <second@customer.example>\r\n\r\nThird mail";
        app(InboundProcessor::class)->process($this->inbox, app(MessageParser::class)->fromRaw($raw));
        $this->assertSame(3, $target->articles()->count());

        // The customer's old link leads to the merged ticket.
        auth()->logout();
        $this->get(app(MagicLinks::class)->create($source, $this->customer))->assertRedirect();
        $this->get(route('portal.show', $source))->assertRedirect(route('portal.show', $target));
        $this->get(route('portal.show', $target))->assertOk()->assertSee('Second mail');
    }

    public function test_merges_that_make_no_sense_are_refused(): void
    {
        $ticket = $this->ticket();
        $deleted = $this->ticket([], TicketState::Deleted);
        $foreign = $this->ticket(['queue_id' => $this->billing->id]);

        $this->actingAs($this->operator);
        $this->post(route('tickets.merge', $ticket), ['target' => $ticket->number])->assertSessionHasErrors('merge');
        $this->post(route('tickets.merge', $ticket), ['target' => $deleted->number])->assertSessionHasErrors('merge');
        $this->post(route('tickets.merge', $ticket), ['target' => $foreign->number])->assertSessionHasErrors('merge');
        $this->post(route('tickets.merge', $foreign), ['target' => $ticket->number])->assertForbidden();
        $this->assertNull($ticket->fresh()->merged_into_id);
    }

    public function test_merge_target_suggestions_only_list_possible_targets(): void
    {
        $ticket = $this->ticket(['subject' => 'Network down again']);
        $open = $this->ticket(['subject' => 'Network down in hall A']);
        $related = $this->ticket(['subject' => 'Network down in hall B']);
        $deleted = $this->ticket(['subject' => 'Network down (spam)'], TicketState::Deleted);
        $merged = $this->ticket(['subject' => 'Network down duplicate']);
        $merged->forceFill(['merged_into_id' => $open->id])->save();
        $foreign = $this->ticket(['subject' => 'Network down billing', 'queue_id' => $this->billing->id]);
        $ticket->related()->attach($related->id);

        $this->actingAs($this->operator);
        $numbers = $this->getJson(route('tickets.merge.suggest', [$ticket, 'q' => 'network']))->assertOk()->json('*.number');

        // Newest first; related tickets are valid merge targets.
        $this->assertSame([$related->number, $open->number], $numbers);
        $this->getJson(route('tickets.merge.suggest', [$ticket, 'q' => 'ne']))->assertExactJson([]);
        $this->getJson(route('tickets.merge.suggest', [$foreign, 'q' => 'network']))->assertForbidden();
    }
}
