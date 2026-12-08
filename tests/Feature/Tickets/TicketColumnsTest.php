<?php

namespace Tests\Feature\Tickets;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\User;
use App\Tickets\TicketColumns;

class TicketColumnsTest extends TicketTestCase
{
    public function test_default_columns_include_the_ticket_age(): void
    {
        $this->travelTo(now()->subDays(3));
        $this->ticket(['subject' => 'Old printer']);
        $this->travelBack();

        $this->actingAs($this->operator)->get(route('tickets.index'))->assertOk()
            ->assertSee(__('tickets.columns.age'))
            ->assertSee('3 d')
            ->assertSee(__('tickets.columns.queue'))
            ->assertDontSee('role="columnheader">'.__('tickets.columns.customer_email').'</span>', false);
    }

    public function test_columns_sort_the_list_both_ways(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]); // sees both queues
        $field = CustomField::create(['key' => 'ref', 'label' => 'Reference', 'type' => 'text']);
        app(\App\Support\Settings::class)->set(TicketColumns::SETTING, ['number', 'subject', 'queue', 'customer', 'age', 'field:'.$field->id]);

        $bob = \App\Models\User::factory()->create(['name' => 'Bob Buyer']);
        $this->travelTo(now()->subDays(2));
        $old = $this->ticket(['subject' => 'Banana', 'queue_id' => $this->billing->id, 'customer_id' => $bob->id]);
        $this->travelBack();
        $new = $this->ticket(['subject' => 'Apple']);
        $old->fieldValues()->create(['custom_field_id' => $field->id, 'value' => 'Z-9']);
        $new->fieldValues()->create(['custom_field_id' => $field->id, 'value' => 'A-1']);

        $list = fn (string $sort) => $this->actingAs($admin)->get(route('tickets.index', ['sort' => $sort]))->assertOk();

        $list('subject:asc')->assertSeeInOrder(['>Apple<', '>Banana<'], false);
        $list('subject:desc')->assertSeeInOrder(['>Banana<', '>Apple<'], false);
        $list('queue:asc')->assertSeeInOrder(['>Banana<', '>Apple<'], false); // Billing before General
        $list('customer:asc')->assertSeeInOrder(['>Banana<', '>Apple<'], false); // Bob before Carl
        $list('age:desc')->assertSeeInOrder(['>Banana<', '>Apple<'], false); // the oldest first
        $list('field:'.$field->id.':asc')->assertSeeInOrder(['>Apple<', '>Banana<'], false);
        $list('oldest')->assertSeeInOrder(['>Banana<', '>Apple<'], false);

        // The sorted header links to the reverse order and shows the direction; the menu shows the column.
        $list('queue:asc')
            ->assertSee('aria-sort="ascending"', false)
            ->assertSee(e(route('tickets.index', ['filter' => 'all', 'state' => 'active', 'sort' => 'queue:desc'])), false)
            ->assertSee(e(route('tickets.index', ['filter' => 'all', 'state' => 'active', 'sort' => 'subject:asc'])), false)
            ->assertSee('<option value="queue:asc" selected>Queue ▲</option>', false);

        // Unknown columns fall back to the last activity; malformed values are refused.
        $list('nonsense:asc')->assertSeeInOrder(['>Apple<', '>Banana<'], false);
        $this->get(route('tickets.index', ['sort' => 'queue;drop']))->assertSessionHasErrors('sort');
    }

    public function test_the_queue_name_links_to_the_queue(): void
    {
        $this->ticket(['subject' => 'Printer']);

        $link = route('tickets.index', ['filter' => 'queue-'.$this->general->id, 'state' => 'active', 'sort' => 'activity']);
        $this->actingAs($this->operator)->get(route('tickets.index', ['state' => 'active', 'sort' => 'activity']))->assertOk()
            ->assertSee('<a href="'.e($link).'">General</a>', false);
    }

    public function test_admins_choose_the_columns_for_everyone(): void
    {
        $contract = CustomField::create(['key' => 'contract', 'label' => 'Contract no.', 'type' => 'text']);
        $vip = CustomField::create(['key' => 'vip', 'label' => 'VIP', 'type' => 'checkbox']);
        // A field of a queue the operator cannot see.
        $billingOnly = CustomField::create(['key' => 'invoice', 'label' => 'Invoice ref', 'type' => 'text', 'queue_id' => $this->billing->id]);

        $ticket = $this->ticket(['subject' => 'Contract question', 'source' => 'phone']);
        CustomFieldValue::create(['ticket_id' => $ticket->id, 'custom_field_id' => $contract->id, 'value' => 'C-4711']);
        CustomFieldValue::create(['ticket_id' => $ticket->id, 'custom_field_id' => $vip->id, 'value' => '1']);

        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        // Operators no longer choose columns; the page and the save are admin only.
        $this->actingAs($this->operator)->get(route('tickets.index'))->assertDontSee('name="columns[]"', false)->assertDontSee('C-4711');
        $this->actingAs($this->operator)->get(route('admin.columns.edit'))->assertForbidden();
        $this->actingAs($this->operator)->put(route('admin.columns.update'), ['columns' => ['number']])->assertForbidden();

        $this->actingAs($admin)->get(route('admin.columns.edit'))->assertOk()
            ->assertSee('value="field:'.$contract->id.'"', false)
            ->assertSee('value="field:'.$billingOnly->id.'"', false);

        $columns = ['number', 'source', 'field:'.$contract->id, 'field:'.$vip->id, 'field:'.$billingOnly->id];
        $this->actingAs($admin)->put(route('admin.columns.update'), ['columns' => $columns])
            ->assertRedirect(route('admin.columns.edit'))->assertSessionHasNoErrors();
        $this->assertSame(['number', 'subject', ...array_slice($columns, 1)], app(TicketColumns::class)->selected());

        // The operator sees the chosen columns, minus the field of a queue they cannot access.
        $this->actingAs($this->operator)->get(route('tickets.index'))->assertOk()
            ->assertSee('Contract no.')->assertSee('C-4711')->assertSee('✓')
            ->assertSee(__('tickets.sources.phone'))
            ->assertDontSee('Invoice ref')
            ->assertDontSee('role="columnheader">'.__('tickets.columns.queue').'</span>', false);

        // Unknown columns are refused.
        $this->actingAs($admin)->put(route('admin.columns.update'), ['columns' => ['password']])->assertSessionHasErrors('columns.0');

        // A deleted field simply disappears; "Back to default" forgets the choice.
        $contract->delete();
        $this->assertSame(['number', 'subject', 'source', 'field:'.$vip->id], app(TicketColumns::class)->selected($this->operator));
        $this->actingAs($admin)->put(route('admin.columns.update'), ['reset' => '1', 'columns' => ['number']]);
        $this->assertSame(TicketColumns::defaults(), app(TicketColumns::class)->selected());
    }

    public function test_admins_set_the_column_order(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->ticket(['subject' => 'Printer', 'source' => 'phone']);

        // Sent in this order: status first, subject last; unknown and repeated keys are dropped.
        $this->actingAs($admin)->put(route('admin.columns.update'), ['columns' => ['status', 'number', 'status', 'source', 'subject']])
            ->assertSessionHasNoErrors();
        $this->assertSame(['status', 'number', 'source', 'subject'], app(TicketColumns::class)->selected());

        $this->actingAs($this->operator)->get(route('tickets.index'))->assertSeeInOrder([
            __('tickets.columns.status').'<span class="sort-arrow"',
            __('tickets.columns.number').'<span class="sort-arrow"',
            __('tickets.columns.source').'<span class="sort-arrow"',
            __('tickets.subject').'<span class="sort-arrow"',
        ], false);

        // The admin page lists the shown columns first, in order, with the subject always included.
        $this->actingAs($admin)->get(route('admin.columns.edit'))->assertOk()
            ->assertSeeInOrder(['value="status"', 'value="number"', 'value="source"', 'value="subject"', 'value="customer"'], false);

        // Without the subject it is put back after the number.
        $this->actingAs($admin)->put(route('admin.columns.update'), ['columns' => ['status', 'number']]);
        $this->assertSame(['status', 'number', 'subject'], app(TicketColumns::class)->selected());

        // The export follows the same order.
        $csv = $this->actingAs($this->operator)->get(route('tickets.export', ['format' => 'csv']))->getContent();
        $this->assertStringStartsWith("\u{FEFF}Status;Number;Subject", $csv);
    }

    public function test_bulk_panel_waits_for_a_selection(): void
    {
        $this->ticket(['subject' => 'Anything']);

        $this->actingAs($this->operator)->get(route('tickets.index'))->assertOk()
            ->assertSee('<details class="card bulk-panel" data-bulk-panel  hidden >', false);
    }

    public function test_age_is_short_and_oldest_sort_exists(): void
    {
        $this->assertSame('5 min', TicketColumns::age(now()->subMinutes(5)));
        $this->assertSame('30 h', TicketColumns::age(now()->subHours(30)));
        $this->assertSame('10 d', TicketColumns::age(now()->subDays(10)));
        $this->assertSame('8 w', TicketColumns::age(now()->subWeeks(8)));

        $this->ticket(['subject' => 'Ancient'])->forceFill(['created_at' => now()->subYear()])->save();
        $this->ticket(['subject' => 'Fresh']);
        $this->actingAs($this->operator)->get(route('tickets.index', ['sort' => 'oldest']))->assertOk()->assertSeeInOrder(['Ancient', 'Fresh']);
    }
}
