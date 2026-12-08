<?php

namespace Tests\Feature\Admin;

use App\Enums\TicketState;
use App\Models\CustomField;
use App\Models\Group;
use App\Models\MailAccount;
use App\Models\Queue;
use App\Models\Signature;
use App\Models\TicketStatus;
use App\Support\Settings;

class OrganisationTest extends AdminTestCase
{
    public function test_status_crud_and_deletion_moves_tickets(): void
    {
        $this->asAdmin()->post(route('admin.statuses.store'), [
            'name' => 'Waiting for customer', 'state' => 'paused', 'color' => '#aa5500', 'position' => '10',
        ])->assertSessionHasNoErrors();

        $waiting = TicketStatus::where('name', 'Waiting for customer')->firstOrFail();
        $this->assertSame('waiting_for_customer', $waiting->slug);
        $this->assertSame(TicketState::Paused, $waiting->state);

        $ticket = $this->ticket(['status_id' => $waiting->id]);

        $this->asAdmin()->delete(route('admin.statuses.destroy', $waiting))->assertSessionHasNoErrors();
        $this->assertModelMissing($waiting);
        $this->assertSame(TicketState::Paused, $ticket->fresh()->state());
    }

    public function test_system_statuses_keep_their_state_and_cannot_be_deleted(): void
    {
        $closed = TicketStatus::forState(TicketState::Closed);

        $this->asAdmin()->put(route('admin.statuses.update', $closed), [
            'name' => 'Solved', 'state' => 'open', 'color' => '#00aa00', 'position' => '4',
        ])->assertSessionHasNoErrors();

        $closed->refresh();
        $this->assertSame('Solved', $closed->name);
        $this->assertSame(TicketState::Closed, $closed->state);
        $this->assertSame('closed', $closed->slug);

        $this->asAdmin()->delete(route('admin.statuses.destroy', $closed))->assertSessionHasErrors('status');
        $this->assertModelExists($closed);

        $this->asAdmin()->post(route('admin.statuses.store'), ['name' => 'Bad', 'state' => 'open', 'color' => 'red', 'position' => '1'])
            ->assertSessionHasErrors('color');
    }

    public function test_custom_fields(): void
    {
        $this->asAdmin()->post(route('admin.fields.store'), [
            'label' => 'Product', 'key' => 'product', 'type' => 'select', 'options' => "Printer\r\nScanner, flatbed\r\n\r\nPrinter",
            'queue_id' => (string) $this->general->id, 'required' => '1', 'active' => '1', 'position' => '1',
        ])->assertSessionHasNoErrors();

        $field = CustomField::where('key', 'product')->firstOrFail();
        $this->assertSame(['Printer', 'Scanner flatbed'], $field->options);
        $this->assertTrue($field->required);

        $this->asAdmin()->post(route('admin.fields.store'), ['label' => 'Dup', 'key' => 'product', 'type' => 'text', 'position' => '1'])
            ->assertSessionHasErrors('key');
        $this->asAdmin()->post(route('admin.fields.store'), ['label' => 'Bad', 'key' => 'Bad Key', 'type' => 'text', 'position' => '1'])
            ->assertSessionHasErrors('key');
        $this->asAdmin()->post(route('admin.fields.store'), ['label' => 'Choice', 'key' => 'choice', 'type' => 'select', 'position' => '1'])
            ->assertSessionHasErrors('options');

        $this->asAdmin()->delete(route('admin.fields.destroy', $field));
        $this->assertModelMissing($field);
    }

    public function test_signatures(): void
    {
        $this->asAdmin()->post(route('admin.signatures.store'), ['name' => 'Support', 'body' => "Regards,\n{{agent.name}}"])->assertSessionHasNoErrors();
        $signature = Signature::firstOrFail();
        $this->general->update(['signature_id' => $signature->id]);

        $this->asAdmin()->get(route('admin.signatures.index'))->assertSee('General')->assertSee('{{agent.name}}');

        $this->asAdmin()->delete(route('admin.signatures.destroy', $signature));
        $this->assertNull($this->general->fresh()->signature_id);
    }

    public function test_html_signatures_are_sanitised_and_keep_placeholders_in_links(): void
    {
        $this->asAdmin()->post(route('admin.signatures.store'), [
            'name' => 'Formatted',
            'format' => 'html',
            'body' => '<p><b>{{agent.name}}</b><br><a href="{{ticket.url}}">Your ticket</a><img src="https://example.com/logo.png" alt="Logo"></p><script>alert(1)</script>',
        ])->assertSessionHasNoErrors();

        $signature = Signature::firstOrFail();
        $this->assertTrue($signature->isHtml());
        $this->assertStringContainsString('<b>{{agent.name}}</b>', $signature->body);
        $this->assertStringContainsString('href="{{ticket.url}}"', $signature->body);
        $this->assertStringContainsString('src="https://example.com/logo.png"', $signature->body);
        $this->assertStringNotContainsString('script', $signature->body);

        $this->asAdmin()->get(route('admin.signatures.index'))->assertSee('{{agent.name}}')->assertDontSee('<b>{{agent.name}}</b>', false);
        $this->asAdmin()->get(route('admin.signatures.edit', $signature))->assertOk()->assertSee('value="html" checked', false);

        // Markup that is only tags (nothing visible) is refused.
        $this->asAdmin()->put(route('admin.signatures.update', $signature), ['name' => 'Formatted', 'format' => 'html', 'body' => '<p><script>x</script></p>'])
            ->assertSessionHasErrors('body');
    }

    public function test_queue_tree_groups_and_cycle_protection(): void
    {
        $support = Group::where('name', 'Support')->firstOrFail();

        $this->asAdmin()->post(route('admin.queues.store'), [
            'name' => 'Hardware', 'parent_id' => (string) $this->general->id, 'position' => '1', 'alert_on_new' => '1',
            'groups' => [(string) $support->id], 'alerts' => [(string) $support->id],
        ])->assertSessionHasNoErrors();

        $hardware = Queue::where('name', 'Hardware')->firstOrFail();
        $this->assertSame($this->general->id, $hardware->parent_id);
        $this->assertTrue((bool) $hardware->groups()->first()->pivot->receives_alerts);

        // General cannot move under its own child.
        $this->asAdmin()->put(route('admin.queues.update', $this->general), ['name' => 'General', 'parent_id' => (string) $hardware->id, 'position' => '0'])
            ->assertSessionHasErrors('parent_id');
        $this->asAdmin()->get(route('admin.queues.edit', $this->general))->assertDontSee('Hardware</option>', false); // not offered as a parent
    }

    public function test_queue_list_shows_the_tree_with_totals_and_inherited_groups(): void
    {
        $support = Group::where('name', 'Support')->firstOrFail();
        $this->general->groups()->sync([$support->id]);
        $hardware = Queue::create(['name' => 'Hardware', 'parent_id' => $this->general->id]);
        $printers = Queue::create(['name' => 'Printers', 'parent_id' => $hardware->id]);
        $this->ticket();
        $this->ticket(['queue_id' => $printers->id]);
        $this->ticket(['queue_id' => $printers->id]);

        $page = $this->asAdmin()->get(route('admin.queues.index'))->assertOk();

        // Nested: General > Hardware > Printers, each child list inside its parent.
        $page->assertSeeInOrder(['General', '<ul role="group">', 'Hardware', '<ul role="group">', 'Printers'], false);
        $page->assertSee(__('admin.queues.summary', ['queues' => 4, 'top' => 2, 'levels' => 3]));
        // General: 1 own ticket, 3 including Hardware > Printers.
        $page->assertSee('1<span class="muted"> / 3</span>', false);
        // Printers is reachable for Support through General.
        $page->assertSee(__('admin.queues.inherited_from', ['queue' => 'General']));
        // Billing has no group at all.
        $page->assertSee(__('admin.queues.no_access'));
        $page->assertSee(route('admin.queues.create', ['parent' => $printers->id]), false);
    }

    public function test_sub_queue_form_is_prefilled_and_shows_the_path(): void
    {
        $hardware = Queue::create(['name' => 'Hardware', 'parent_id' => $this->general->id]);

        $this->asAdmin()->get(route('admin.queues.create', ['parent' => $hardware->id]))
            ->assertOk()
            ->assertSee(__('admin.queues.new_sub'))
            ->assertSee('<option value="'.$hardware->id.'" selected>', false)
            ->assertSeeInOrder([__('admin.queues.inside'), 'General', 'Hardware']);

        $this->asAdmin()->get(route('admin.queues.edit', $this->general))
            ->assertSeeInOrder([__('admin.queues.contains'), 'Hardware']);
    }

    public function test_queues_can_be_reordered_and_moved_by_drag_and_drop(): void
    {
        $a = Queue::create(['name' => 'A', 'parent_id' => $this->general->id, 'position' => 1]);
        $b = Queue::create(['name' => 'B', 'parent_id' => $this->general->id, 'position' => 2]);
        $c = Queue::create(['name' => 'C', 'parent_id' => $this->general->id, 'position' => 3]);
        $children = fn () => Queue::where('parent_id', $this->general->id)->orderBy('position')->pluck('name')->all();

        // C in front of A.
        $this->asAdmin()->postJson(route('admin.queues.move', $c), ['parent_id' => $this->general->id, 'before_id' => $a->id])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertSame(['C', 'A', 'B'], $children());

        // C to the end.
        $this->asAdmin()->postJson(route('admin.queues.move', $c), ['parent_id' => $this->general->id, 'before_id' => null])->assertOk();
        $this->assertSame(['A', 'B', 'C'], $children());

        // B into A, then A to the top level before General.
        $this->asAdmin()->postJson(route('admin.queues.move', $b), ['parent_id' => $a->id])->assertOk();
        $this->assertSame($a->id, $b->fresh()->parent_id);
        $this->assertSame(['A', 'C'], $children());

        $this->asAdmin()->postJson(route('admin.queues.move', $a), ['parent_id' => null, 'before_id' => $this->general->id])->assertOk();
        $this->assertNull($a->fresh()->parent_id);
        $this->assertSame(['Billing', 'A', 'General'], Queue::whereNull('parent_id')->orderBy('position')->pluck('name')->all());
        // Its sub-queue moved along.
        $this->assertSame($a->id, $b->fresh()->parent_id);
    }

    public function test_a_queue_cannot_be_dropped_into_its_own_branch(): void
    {
        $child = Queue::create(['name' => 'Child', 'parent_id' => $this->general->id]);
        $grandchild = Queue::create(['name' => 'Grandchild', 'parent_id' => $child->id]);

        foreach ([$this->general, $child, $grandchild] as $target) {
            $this->asAdmin()->postJson(route('admin.queues.move', $this->general), ['parent_id' => $target->id])
                ->assertStatus(422)->assertJson(['message' => __('admin.queues.parent_cycle')]);
        }
        $this->assertNull($this->general->fresh()->parent_id);

        $this->asAdmin()->postJson(route('admin.queues.move', $child), ['parent_id' => 999999])->assertStatus(422);
        $this->actingAs(\App\Models\User::factory()->operator()->create(['mfa_enabled' => false]))
            ->postJson(route('admin.queues.move', $child), ['parent_id' => null])->assertForbidden();
    }

    public function test_queue_deletion_rules(): void
    {
        $child = Queue::create(['name' => 'Child', 'parent_id' => $this->billing->id]);
        $account = MailAccount::create(['name' => 'Box', 'email' => 'box@example.com', 'default_queue_id' => $this->billing->id]);
        app(Settings::class)->set('prefilter_spam_target', (string) $this->billing->id);

        $this->ticket(['queue_id' => $this->billing->id]);
        $this->asAdmin()->delete(route('admin.queues.destroy', $this->billing))->assertSessionHasErrors('queue');

        \App\Models\Ticket::where('queue_id', $this->billing->id)->delete();
        $this->asAdmin()->delete(route('admin.queues.destroy', $this->billing))->assertSessionHasNoErrors();

        $this->assertModelMissing($this->billing);
        $this->assertNull($child->fresh()->parent_id);
        $this->assertNull($account->fresh()->default_queue_id);
        app(Settings::class)->flush();
        $this->assertSame('default', app(Settings::class)->get('prefilter_spam_target'));
    }

    public function test_group_membership_grants_queue_access(): void
    {
        $this->asAdmin()->post(route('admin.groups.store'), [
            'name' => 'Accounting', 'icon' => '€', 'members' => [(string) $this->operator->id], 'queues' => [(string) $this->billing->id],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->operator->fresh()->canAccessQueue($this->billing->id));

        // Customers cannot be made group members.
        $group = Group::where('name', 'Accounting')->firstOrFail();
        $this->asAdmin()->put(route('admin.groups.update', $group), ['name' => 'Accounting', 'members' => [(string) $this->customer->id]])
            ->assertSessionHasErrors('members.0');

        $this->asAdmin()->delete(route('admin.groups.destroy', $group));
        $this->assertFalse($this->operator->fresh()->canAccessQueue($this->billing->id));
    }
}
