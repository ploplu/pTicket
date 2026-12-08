<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Models\Macro;
use App\Models\Queue;
use App\Models\TextModule;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Models\User;

class AgentToolsTest extends TicketTestCase
{
    public function test_canned_replies_are_offered_filled_in_for_the_ticket(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->post(route('admin.text-modules.store'), [
            'name' => 'Thanks', 'keyword' => 'Thx', 'body' => "Hello {{customer.name}},\nthanks for ticket {{ticket.number}}.\n{{agent.name}}", 'active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('thx', TextModule::sole()->keyword);

        $sub = Queue::create(['name' => 'General EU', 'parent_id' => $this->general->id]);
        TextModule::create(['name' => 'Billing only', 'keyword' => 'inv', 'body' => 'Invoice', 'queue_id' => $this->billing->id]);
        TextModule::create(['name' => 'General tree', 'keyword' => 'gen', 'body' => 'General', 'queue_id' => $this->general->id]);
        TextModule::create(['name' => 'Off', 'keyword' => 'off', 'body' => 'x', 'active' => false]);

        $ticket = $this->ticket(['queue_id' => $sub->id]);
        $page = $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('<script type="application/json" id="text-modules">', false)
            ->assertSee('data-text-modules', false);

        preg_match('#<script type="application/json" id="text-modules">(.*?)</script>#s', $page->getContent(), $m);
        $modules = collect(json_decode($m[1], true))->keyBy('keyword');
        $this->assertSame(['gen', 'thx'], $modules->keys()->sort()->values()->all()); // own queue tree + all queues
        $this->assertSame("Hello Carl Customer,\nthanks for ticket {$ticket->number}.\nOlivia Operator", $modules['thx']['text']);

        // Keywords: unique and simple; typos in placeholders are refused.
        $this->actingAs($admin)->post(route('admin.text-modules.store'), ['name' => 'X', 'keyword' => 'thx', 'body' => 'x'])->assertSessionHasErrors('keyword');
        $this->actingAs($admin)->post(route('admin.text-modules.store'), ['name' => 'X', 'keyword' => 'a b', 'body' => 'x'])->assertSessionHasErrors('keyword');
        $this->actingAs($admin)->post(route('admin.text-modules.store'), ['name' => 'X', 'keyword' => 'xy', 'body' => '{{ticket.numbr}}'])->assertSessionHasErrors('body');
    }

    public function test_the_canned_replies_button_shows_even_without_canned_replies(): void
    {
        $page = $this->actingAs($this->operator)->get(route('tickets.show', $this->ticket()))->assertOk()
            ->assertSee('<script type="application/json" id="text-modules">[]</script>', false)
            ->assertSee(__('tickets.text_modules.none'));

        // In the reply and forward editors; the note editor only gets it when there are canned replies.
        $this->assertSame(2, substr_count($page->getContent(), 'data-text-modules '));
    }

    public function test_macros_apply_several_changes_and_a_note(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $paused = TicketStatus::forState(TicketState::Paused);
        $incident = TicketType::where('slug', 'incident')->sole();

        $this->actingAs($admin)->post(route('admin.macros.store'), [
            'name' => 'Take it', 'icon' => '🙋', 'position' => '1', 'active' => '1',
            'status_id' => (string) $paused->id, 'owner' => 'me', 'priority' => '2', 'type_id' => (string) $incident->id,
            'add_tags' => 'hardware', 'note' => 'Taken by {{agent.name}}',
        ])->assertSessionHasNoErrors();
        $macro = Macro::sole();
        $this->actingAs($admin)->post(route('admin.macros.store'), ['name' => 'Empty', 'position' => '2'])->assertSessionHasErrors('status_id');

        $ticket = $this->ticket([], TicketState::Open);
        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertSee(route('tickets.macro', [$ticket, $macro]), false)->assertSee('🙋 Take it');
        $this->post(route('tickets.macro', [$ticket, $macro]))->assertRedirect(route('tickets.show', $ticket))->assertSessionHasNoErrors();

        $ticket->refresh();
        $this->assertSame($paused->id, $ticket->status_id);
        $this->assertSame($this->operator->id, $ticket->owner_id);
        $this->assertSame(2, $ticket->priority);
        $this->assertSame($incident->id, $ticket->type_id);
        $this->assertSame(['hardware'], $ticket->tags->pluck('slug')->all());
        $this->assertSame('Taken by Olivia Operator', $ticket->articles()->where('type', 'note')->value('body_text'));
        $this->assertContains('macro_applied', $ticket->history->pluck('action')->all());
    }

    public function test_macros_run_on_the_selected_tickets(): void
    {
        $macro = Macro::create(['name' => 'Low', 'changes' => ['priority' => 5]]);
        $a = $this->ticket();
        $b = $this->ticket();
        $foreign = $this->ticket(['queue_id' => $this->billing->id]);

        $this->actingAs($this->operator)->get(route('tickets.index'))->assertSee('name="macro_id"', false);
        $this->post(route('tickets.macro.bulk'), ['ids' => [$a->id, $b->id, $foreign->id], 'macro_id' => $macro->id])
            ->assertSessionHas('status', __('tickets.macros.applied_many', ['name' => 'Low', 'count' => 2]))
            ->assertSessionHasErrors('bulk');
        $this->assertSame([5, 5, 3], [$a->fresh()->priority, $b->fresh()->priority, $foreign->fresh()->priority]);

        // Inactive macros cannot be run.
        $macro->update(['active' => false]);
        $this->post(route('tickets.macro', [$a, $macro]))->assertNotFound();
    }
}
