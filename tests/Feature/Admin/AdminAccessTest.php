<?php

namespace Tests\Feature\Admin;

use App\Models\User;

class AdminAccessTest extends AdminTestCase
{
    /** @return list<string> */
    private function pages(): array
    {
        return [
            route('admin.index'), route('admin.settings'), route('admin.statuses.index'), route('admin.statuses.create'),
            route('admin.fields.index'), route('admin.fields.create'), route('admin.signatures.index'), route('admin.signatures.create'),
            route('admin.groups.index'), route('admin.groups.create'), route('admin.queues.index'), route('admin.queues.create'),
            route('admin.queues.edit', $this->general), route('admin.mail-accounts.index'), route('admin.mail-accounts.create'),
            route('admin.staff.index'), route('admin.staff.create'), route('admin.staff.edit', $this->operator),
            route('admin.customers.index'), route('admin.customers.edit', $this->customer),
            route('admin.prefilter.index'), route('admin.prefilter.create'), route('admin.prefilter.test'),
            route('admin.event-rules.index'), route('admin.event-rules.create'), route('admin.api-keys.index'),
        ];
    }

    public function test_every_admin_page_renders_for_admins(): void
    {
        foreach ($this->pages() as $url) {
            $this->asAdmin()->get($url)->assertOk();
        }
    }

    public function test_operators_customers_and_guests_are_kept_out(): void
    {
        foreach ($this->pages() as $url) {
            $this->actingAs($this->operator)->get($url)->assertForbidden();
        }

        $this->actingAs($this->customer)->get(route('admin.index'))->assertForbidden();
        $this->post(route('logout'));
        $this->get(route('admin.index'))->assertRedirect(route('login'));
    }

    public function test_top_bar_has_the_new_ticket_button_for_staff(): void
    {
        $button = 'class="btn btn-sm new-ticket';

        $this->actingAs($this->operator)->get(route('home'))->assertSee($button, false)->assertSee(route('tickets.create'), false);
        $this->asAdmin()->get(route('admin.index'))->assertSee($button, false);
        // Moved out of the sidebar, not duplicated.
        $this->actingAs($this->operator)->get(route('tickets.index'))->assertDontSee('class="nav-item" href="'.route('tickets.create').'"', false);

        $this->actingAs($this->customer)->get(route('portal.index'))->assertOk()->assertDontSee(route('tickets.create'), false);
    }

    public function test_top_bar_links_to_the_admin_panel_for_admins_only(): void
    {
        $this->asAdmin()->get(route('home'))->assertSee('class="topnav-link"', false)->assertSee(route('admin.index'), false);
        $this->actingAs($this->operator)->get(route('home'))->assertDontSee(route('admin.index'), false);
    }

    public function test_admin_pages_show_the_grouped_admin_menu_instead_of_ticket_filters(): void
    {
        $this->asAdmin()->get(route('admin.queues.index'))
            ->assertSeeInOrder(array_map(fn ($group) => __('admin.menu.groups.'.$group), array_keys(\App\Support\AdminMenu::GROUPS)))
            ->assertSee('topnav-link wide-only active', false)
            ->assertDontSee(route('tickets.index', ['filter' => 'mine']), false);

        // The overview lists every section (the audit log once the Admin role is given it).
        \App\Models\Role::system('admin')->update(['permissions' => ['audit:read']]);
        $this->admin->refreshAccess();
        $response = $this->asAdmin()->get(route('admin.index'))->assertOk();
        foreach (\App\Support\AdminMenu::GROUPS as $sections) {
            foreach ($sections as $key => $route) {
                $response->assertSee(route($route), false);
                // Every section has its own icon.
                $this->assertArrayHasKey($key, \App\Support\AdminMenu::ICONS);
                $response->assertSee(\App\Support\AdminMenu::icon($key));
            }
        }
    }

    public function test_staff_and_customer_routes_reject_the_other_kind(): void
    {
        $this->asAdmin()->get(route('admin.staff.edit', $this->customer))->assertNotFound();
        $this->asAdmin()->get(route('admin.customers.edit', $this->operator))->assertNotFound();
    }

    public function test_deactivated_users_are_signed_out_on_their_next_request(): void
    {
        $this->actingAs($this->operator)->get(route('home'))->assertOk();

        $this->operator->forceFill(['is_active' => false])->save();

        $this->actingAs(User::find($this->operator->id))->get(route('home'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
