<?php

namespace Tests\Feature\Tickets;

class RelatedTicketsTest extends TicketTestCase
{
    public function test_tickets_are_linked_both_ways_and_unlinked(): void
    {
        $printer = $this->ticket(['subject' => 'Printer on fire']);
        $smoke = $this->ticket(['subject' => 'Smoke on the third floor']);

        $this->actingAs($this->operator)->post(route('tickets.related.store', $printer), ['related' => '#'.$smoke->number])
            ->assertSessionHasNoErrors();

        $this->assertSame([$smoke->id], $printer->related()->pluck('tickets.id')->all());
        $this->assertSame([$printer->id], $smoke->related()->pluck('tickets.id')->all());
        $this->assertSame([null, $smoke->number], [$printer->history->last()->old_value, $printer->history->last()->new_value]);
        $this->assertSame('link_added', $smoke->fresh()->history->last()->action);

        $this->get(route('tickets.show', $smoke))->assertSee('Printer on fire')->assertSee(route('tickets.related.destroy', [$smoke, $printer]), false);

        // Linking twice changes nothing.
        $this->post(route('tickets.related.store', $smoke), ['related' => $printer->number])->assertSessionHasNoErrors();
        $this->assertSame(1, $printer->related()->count());

        $this->delete(route('tickets.related.destroy', [$smoke, $printer]))->assertSessionHasNoErrors();
        $this->assertSame(0, $printer->related()->count() + $smoke->related()->count());
        $this->assertSame('link_removed', $printer->fresh()->history->last()->action);
    }

    public function test_suggestions_list_visible_unlinked_tickets_from_three_characters(): void
    {
        $printer = $this->ticket(['subject' => 'Printer on fire']);
        $smoke = $this->ticket(['subject' => 'Smoke on the third floor']);
        $linked = $this->ticket(['subject' => 'Smoke detector beeping']);
        $foreign = $this->ticket(['subject' => 'Smoke in billing', 'queue_id' => $this->billing->id]);
        $printer->related()->attach($linked->id);

        $this->actingAs($this->operator);
        $url = fn (string $q) => route('tickets.related.suggest', [$printer, 'q' => $q]);

        $this->getJson($url('Sm'))->assertOk()->assertExactJson([]);
        $this->getJson($url('smoke'))->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.number', $smoke->number)->assertJsonPath('0.subject', 'Smoke on the third floor');
        $this->getJson($url('#'.$smoke->number))->assertJsonPath('0.number', $smoke->number);
        $this->getJson($url('Printer'))->assertExactJson([]); // Not the ticket itself.
        $this->getJson($url('%%%'))->assertExactJson([]); // Wildcards are literal.
        $underscore = $this->ticket(['subject' => 'Path c:_tmp_x missing']);
        $this->getJson($url('c:_tmp'))->assertJsonCount(1)->assertJsonPath('0.number', $underscore->number);
        $this->getJson($url('c:_t_p'))->assertExactJson([]);

        $this->getJson(route('tickets.related.suggest', [$foreign, 'q' => 'smoke']))->assertForbidden();
    }

    public function test_only_visible_tickets_can_be_linked_or_seen(): void
    {
        $mine = $this->ticket();
        $foreign = $this->ticket(['subject' => 'Billing secret', 'queue_id' => $this->billing->id]);

        $this->actingAs($this->operator)->post(route('tickets.related.store', $mine), ['related' => $foreign->number])
            ->assertSessionHasErrors(['related' => __('tickets.related_not_found', ['number' => $foreign->number])]);
        $this->post(route('tickets.related.store', $mine), ['related' => $mine->number])->assertSessionHasErrors('related');
        $this->post(route('tickets.related.store', $foreign), ['related' => $mine->number])->assertForbidden();

        // Linked by someone who sees both: the operator still does not see the foreign one.
        $mine->related()->attach($foreign->id);
        $this->get(route('tickets.show', $mine))->assertOk()->assertDontSee('Billing secret')->assertSee(__('tickets.related_none'));
    }
}
