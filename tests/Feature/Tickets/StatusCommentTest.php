<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\TicketStatus;
use App\Models\User;

class StatusCommentTest extends TicketTestCase
{
    public function test_statuses_have_a_comment_and_can_be_switched_off(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->post(route('admin.statuses.store'), [
            'name' => 'Waiting for supplier', 'state' => 'paused', 'color' => '#aa8800', 'position' => '25',
            'comment' => 'Use when the part is on order.', 'active' => '1',
        ])->assertSessionHasNoErrors();
        $supplier = TicketStatus::where('name', 'Waiting for supplier')->sole();
        $this->assertSame('Use when the part is on order.', $supplier->comment);
        $this->assertTrue($supplier->active);

        // Staff see the comment on the ticket and as a tooltip.
        $ticket = $this->ticket([], TicketState::Open);
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['status_id' => $supplier->id])->assertSessionHasNoErrors();
        $this->get(route('tickets.show', $ticket))->assertSee('<div class="hint">Use when the part is on order.</div>', false)
            ->assertSee('title="Use when the part is on order."', false);

        // Switched off: no longer offered or accepted, but the ticket keeps it.
        $this->actingAs($admin)->put(route('admin.statuses.update', $supplier), ['name' => 'Waiting for supplier', 'state' => 'paused', 'color' => '#aa8800', 'position' => '25'])
            ->assertSessionHasNoErrors();
        $this->assertFalse($supplier->fresh()->active);
        $this->assertSame($supplier->id, $ticket->fresh()->status_id);

        $other = $this->ticket([], TicketState::Open);
        $this->actingAs($this->operator)->get(route('tickets.show', $other))->assertDontSee('>Waiting for supplier</option>', false);
        $this->get(route('tickets.show', $ticket))->assertSee('>Waiting for supplier</option>', false); // still its current status
        $this->patch(route('tickets.update', $other), ['status_id' => $supplier->id])->assertSessionHasErrors('status_id');

        // Built-in statuses stay active whatever is sent.
        $open = TicketStatus::forState(TicketState::Open);
        $this->actingAs($admin)->put(route('admin.statuses.update', $open), ['name' => $open->name, 'color' => $open->color, 'position' => (string) $open->position])
            ->assertSessionHasNoErrors();
        $this->assertTrue($open->fresh()->active);
    }
}
