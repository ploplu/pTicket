<?php

namespace Tests\Feature\Portal;

use App\Models\Organization;
use App\Models\User;
use App\Portal\MagicLinks;
use Tests\Feature\Tickets\TicketTestCase;

class OrganizationsTest extends TicketTestCase
{
    public function test_customers_join_by_domain_and_admins_manage_organizations(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $before = User::factory()->create(['email' => 'early@acme.lu']);

        $this->actingAs($admin)->post(route('admin.organizations.store'), ['name' => 'ACME', 'domains' => "@Acme.lu, acme-group.com\nacme.lu"])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', __('admin.organizations.saved', ['count' => 1]));
        $acme = Organization::sole();
        $this->assertSame(['acme.lu', 'acme-group.com'], $acme->domainList());
        $this->assertSame($acme->id, $before->fresh()->organization_id); // existing customer claimed

        // New customers from the domain join by themselves; other domains and staff do not.
        $this->assertSame($acme->id, User::factory()->create(['email' => 'new@acme-group.com'])->organization_id);
        $this->assertNull(User::factory()->create(['email' => 'x@sub.acme.lu'])->organization_id);
        $this->assertNull(User::factory()->operator()->create(['email' => 'agent@acme.lu'])->organization_id);

        // A domain belongs to one organization only.
        $this->actingAs($admin)->post(route('admin.organizations.store'), ['name' => 'Other', 'domains' => 'acme.lu'])->assertSessionHasErrors('domains');
        $this->actingAs($admin)->post(route('admin.organizations.store'), ['name' => 'Bad', 'domains' => 'not a domain!'])->assertSessionHasErrors('domains');

        $this->actingAs($admin)->get(route('admin.organizations.edit', $acme))->assertOk()->assertSee('early@acme.lu');
        $this->actingAs($this->operator)->get(route('admin.organizations.index'))->assertForbidden();
    }

    public function test_staff_see_the_organization_and_find_its_tickets(): void
    {
        $acme = Organization::create(['name' => 'ACME Corp']);
        $this->customer->forceFill(['organization_id' => $acme->id])->save();
        $ticket = $this->ticket(['subject' => 'Printer']);
        $this->ticket(['subject' => 'Other', 'customer_id' => User::factory()->create()->id]);

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertSee('🏢 ACME Corp');
        $this->get(route('tickets.index', ['q' => 'acme']))->assertSee('Printer')->assertDontSee('>Other<', false);
    }

    public function test_shared_organizations_see_each_others_tickets_in_the_portal(): void
    {
        $acme = Organization::create(['name' => 'ACME', 'domains' => 'acme.lu', 'shared' => false]);
        $anna = User::factory()->create(['name' => 'Anna', 'email' => 'anna@acme.lu', 'password' => 'Secret-123456', 'mfa_enabled' => false]);
        $ben = User::factory()->create(['name' => 'Ben', 'email' => 'ben@acme.lu', 'password' => 'Secret-123456', 'mfa_enabled' => false]);
        $annasTicket = $this->ticket(['subject' => 'Anna printer', 'customer_id' => $anna->id]);

        // Not shared: Ben sees only his own.
        $this->actingAs($ben)->get(route('portal.index'))->assertDontSee('Anna printer');
        $this->get(route('portal.show', $annasTicket))->assertNotFound(); // the portal does not reveal other tickets

        $acme->update(['shared' => true]);
        $ben->refresh();
        $this->get(route('portal.index'))->assertSee(__('portal.org_tickets', ['name' => 'ACME']))->assertSee('Anna printer')->assertSee(__('portal.opened_by', ['name' => 'Anna']));
        $this->get(route('portal.show', $annasTicket))->assertOk();

        // Ben answers as himself, not as Anna.
        $this->post(route('portal.reply', $annasTicket), ['body' => 'Same problem here.'])->assertRedirect();
        $this->assertSame($ben->id, $annasTicket->articles()->latest('id')->value('author_id'));

        // Other customers still cannot.
        $this->actingAs($this->customer)->get(route('portal.show', $annasTicket))->assertNotFound(); // the portal does not reveal other tickets
        // A magic link still covers its one ticket only.
        auth()->logout();
        $this->get(app(MagicLinks::class)->create($annasTicket, $anna))->assertRedirect();
        $this->get(route('portal.show', $this->ticket(['customer_id' => $ben->id])))->assertRedirect(route('login')); // not covered by the link: sign in first
    }
}
