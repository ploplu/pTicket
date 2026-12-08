<?php

namespace Tests\Feature\Tickets;

use App\Models\ApiKey;
use App\Models\Tag;
use App\Models\User;

class TagTest extends TicketTestCase
{
    private function tag(\App\Models\Ticket $ticket, string $tags): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['tags' => $tags]);
    }

    public function test_names_are_cleaned_and_deduplicated_case_insensitively(): void
    {
        $this->assertSame(['VIP', 'needs refund'], Tag::parse(' VIP ,vip,, needs  refund'));
        $this->assertSame(['needs refund'], Tag::parse(['needs   refund ']));
        $this->assertSame(str_repeat('x', 50), Tag::parse(str_repeat('x', 60))[0]);
        $this->assertSame([], Tag::parse(' , ,'));
    }

    public function test_tagging_a_ticket_creates_and_reuses_tags_and_is_recorded(): void
    {
        $ticket = $this->ticket();
        $ticket->forceFill(['audit_enabled' => true])->save();

        $this->tag($ticket, 'VIP, Refund')->assertRedirect(route('tickets.show', $ticket))->assertSessionHasNoErrors();
        $this->assertSame(['Refund', 'VIP'], $ticket->tags()->pluck('name')->all());

        // "vip" is the existing "VIP"; "Bug" is new; "Refund" goes.
        $this->tag($this->ticket(), 'vip');
        $this->tag($ticket, 'vip, Bug');
        $this->assertSame(['Bug', 'VIP'], $ticket->tags()->pluck('name')->all());
        $this->assertSame(3, Tag::count());

        $this->assertDatabaseHas('ticket_history', ['ticket_id' => $ticket->id, 'action' => 'tags_changed', 'old_value' => 'Refund, VIP', 'new_value' => 'Bug, VIP']);

        // An empty field removes all tags; the tags themselves stay.
        $this->tag($ticket, '');
        $this->assertSame(0, $ticket->tags()->count());
        $this->assertSame(3, Tag::count());

        // Saving other properties without the field leaves tags alone.
        $this->tag($ticket, 'VIP');
        $this->actingAs($this->operator)->patch(route('tickets.update', $ticket), ['priority' => 1]);
        $this->assertSame(['VIP'], $ticket->tags()->pluck('name')->all());
    }

    public function test_ticket_page_and_list_show_tags_and_filter_by_them(): void
    {
        $vip = $this->ticket(['subject' => 'Printer on fire']);
        $plain = $this->ticket(['subject' => 'Paper jam']);
        $hidden = $this->ticket(['subject' => 'Invoice wrong', 'queue_id' => $this->billing->id]);
        $this->tag($vip, 'VIP');
        $this->actingAs(User::factory()->admin()->create(['mfa_enabled' => false]))->patch(route('tickets.update', $hidden), ['tags' => 'Secret']);

        $this->actingAs($this->operator)->get(route('tickets.show', $vip))
            ->assertOk()
            ->assertSee('value="VIP"', false)
            ->assertSee('data-tag-input', false)
            ->assertSee(route('tickets.index', ['filter' => 'all', 'state' => 'all', 'tag' => 'vip']));

        $this->actingAs($this->operator)->get(route('tickets.index', ['state' => 'all']))
            ->assertSee('Printer on fire')->assertSee('class="tag tag-c', false)
            // The tag menu only offers tags on tickets the operator can see.
            ->assertSee('<option value="vip"', false)->assertDontSee('Secret');

        $this->actingAs($this->operator)->get(route('tickets.index', ['state' => 'all', 'tag' => 'VIP']))
            ->assertSee('Printer on fire')->assertDontSee('Paper jam');

        // The search box also finds tags.
        $this->actingAs($this->operator)->get(route('tickets.index', ['state' => 'all', 'q' => 'vi']))
            ->assertSee('Printer on fire')->assertDontSee('Paper jam');
        $this->assertNotNull($plain);
    }

    public function test_bulk_add_and_remove_tags(): void
    {
        $a = $this->ticket();
        $b = $this->ticket();
        $this->tag($a, 'Old');

        $this->actingAs($this->operator)->post(route('tickets.bulk'), ['ids' => [$a->id, $b->id], 'add_tags' => 'Urgent, Q4'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Old', 'Q4', 'Urgent'], $a->tags()->pluck('name')->all());
        $this->assertSame(['Q4', 'Urgent'], $b->tags()->pluck('name')->all());

        $this->actingAs($this->operator)->post(route('tickets.bulk'), ['ids' => [$a->id, $b->id], 'remove_tags' => 'q4']);
        $this->assertSame(['Old', 'Urgent'], $a->tags()->pluck('name')->all());
        $this->assertSame(['Urgent'], $b->tags()->pluck('name')->all());
    }

    public function test_admins_rename_recolour_merge_and_delete_tags(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        [$a, $b, $c] = [$this->ticket(), $this->ticket(), $this->ticket()];
        $this->tag($a, 'bug');
        $this->tag($b, 'Bugs, Defect');
        $this->tag($c, 'Defect');
        $bugs = Tag::where('slug', 'bugs')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.tags.index'))->assertOk()->assertSee('Defect')->assertSee('2 tickets');

        $this->actingAs($admin)->put(route('admin.tags.update', $bugs), ['name' => 'Bugs', 'color' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, $bugs->fresh()->color);

        // Renaming "Bugs" to "BUG" merges it into the existing "bug".
        $this->actingAs($admin)->put(route('admin.tags.update', $bugs), ['name' => 'BUG', 'color' => 5])
            ->assertSessionHas('status', __('admin.tags.merged', ['from' => 'Bugs', 'into' => 'bug']));
        $this->assertModelMissing($bugs);
        $this->assertSame(['bug', 'Defect'], $b->tags()->pluck('name')->all());

        $defect = Tag::where('slug', 'defect')->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.tags.destroy', $defect));
        $this->assertModelMissing($defect);
        $this->assertSame(0, $c->tags()->count());

        $this->actingAs($this->operator)->get(route('admin.tags.index'))->assertForbidden();
    }

    public function test_api_reads_sets_and_filters_tags(): void
    {
        [, $key] = ApiKey::generate($this->operator, 'CRM', ApiKey::SCOPES);
        $ticket = $this->ticket();
        $other = $this->ticket();

        $this->withHeader('X-Api-Key', $key)->patchJson("/api/v1/tickets/{$ticket->id}", ['tags' => ['VIP', 'from-crm']])
            ->assertOk()->assertJsonPath('data.tags', ['from-crm', 'VIP']);

        $this->withHeader('X-Api-Key', $key)->getJson('/api/v1/tickets?tag=vip')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ticket->id);

        $this->withHeader('X-Api-Key', $key)->patchJson("/api/v1/tickets/{$ticket->id}", ['tags' => []])
            ->assertOk()->assertJsonPath('data.tags', []);
        $this->withHeader('X-Api-Key', $key)->getJson("/api/v1/tickets/{$other->id}")->assertJsonPath('data.tags', []);
    }

    public function test_the_list_accepts_empty_filter_values(): void
    {
        $this->ticket(['subject' => 'Printer 1 jammed']);

        $this->actingAs($this->operator)
            ->get('/tickets?filter=queue-'.$this->general->id.'&q=1&state=active&tag=&sort=activity')
            ->assertOk()->assertSee('Printer 1 jammed');
        $this->get('/tickets?filter=&q=&state=&tag=&sort=')->assertOk();
    }
}
