<?php

namespace Tests\Feature\Portal;

use App\Models\PortalLink;
use App\Models\User;
use App\Support\Translations;
use Tests\Feature\Tickets\TicketTestCase;

class PortalLinksTest extends TicketTestCase
{
    public function test_admins_manage_links_and_visitors_see_them(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($this->operator)->get(route('admin.portal-links.index'))->assertForbidden();

        // Script addresses are refused.
        foreach (['javascript:alert(1)', 'data:text/html,x', 'www.example.lu', 'https://x.lu/"onmouseover'] as $bad) {
            $this->actingAs($admin)->post(route('admin.portal-links.store'), ['label' => 'Bad', 'url' => $bad, 'placement' => 'footer', 'position' => '1', 'active' => '1'])
                ->assertSessionHasErrors('url');
        }

        $this->actingAs($admin)->post(route('admin.portal-links.store'), ['label' => 'Privacy policy', 'url' => 'https://www.example.lu/privacy', 'placement' => 'footer', 'position' => '20', 'new_tab' => '1', 'active' => '1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.portal-links.store'), ['label' => 'Our website', 'url' => 'https://www.example.lu/', 'placement' => 'header', 'position' => '10', 'active' => '1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.portal-links.store'), ['label' => 'Hidden', 'url' => '/hidden', 'placement' => 'footer', 'position' => '30'])
            ->assertSessionHasNoErrors(); // not active
        $this->assertSame(3, PortalLink::count());

        // Visitors see them in the header and footer; inactive ones do not show.
        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSee('<nav class="portal-links portal-links-header"', false)
            ->assertSee('<a href="https://www.example.lu/" >Our website</a>', false)
            ->assertSee('<a href="https://www.example.lu/privacy"  target="_blank" rel="noopener noreferrer" >Privacy policy', false)
            ->assertSee('<footer class="site-footer">', false)
            ->assertDontSee('/hidden');
        $this->get(route('login'))->assertSee('Privacy policy');

        // Customers too, in their language; staff screens stay without them.
        $this->actingAs($admin)->post(route('admin.languages.store'), ['code' => 'fr', 'name' => 'Français']);
        $this->actingAs($admin)->get(route('admin.languages.edit', ['fr', 'content']))->assertSee('Privacy policy');
        app(Translations::class)->save('fr', Translations::CONTENT, ['portal_link.'.PortalLink::where('label', 'Privacy policy')->value('id').'.label' => 'Protection des données']);
        auth()->logout();
        $this->get('/?lang=fr')->assertOk()->assertSee('Protection des données')->assertDontSee('Privacy policy');
        $this->actingAs($this->customer)->get(route('portal.index'))->assertSee('Protection des données'); // still in French (same session)
        $this->actingAs($this->operator)->get(route('tickets.index'))->assertDontSee('site-footer', false)->assertDontSee('portal-links-header', false);
    }
}
