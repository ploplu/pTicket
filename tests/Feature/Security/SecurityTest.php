<?php

namespace Tests\Feature\Security;

use App\Support\GeoIp;
use App\Support\Settings;
use Tests\Concerns\InstalledApp;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use InstalledApp;

    private function fakeCountry(?string $country): void
    {
        $this->app->instance(GeoIp::class, new class($country) extends GeoIp
        {
            public function __construct(private readonly ?string $fixed) {}

            public function country(string $ip): ?string
            {
                return $this->fixed;
            }
        });
    }

    public function test_security_headers(): void
    {
        $response = $this->get(route('login'))->assertOk();

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9+\/=]+'/", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);

        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_csrf_is_enforced(): void
    {
        // The test kernel skips CSRF unless explicitly re-enabled.
        $this->app['env'] = 'production';

        $this->post(route('login.store'), ['email' => 'a@b.c', 'password' => 'x'])->assertStatus(419);
    }

    public function test_deny_list_blocks_listed_countries(): void
    {
        app(Settings::class)->set('geo_mode', 'deny');
        app(Settings::class)->set('geo_countries', ['CN', 'RU']);

        $this->fakeCountry('CN');
        $this->get(route('login'))->assertForbidden();

        $this->fakeCountry('LU');
        $this->get(route('login'))->assertOk();
    }

    public function test_allow_list_only_admits_listed_countries(): void
    {
        app(Settings::class)->set('geo_mode', 'allow');
        app(Settings::class)->set('geo_countries', ['LU', 'BE', 'FR', 'DE']);

        $this->fakeCountry('US');
        $this->get(route('login'))->assertForbidden();

        $this->fakeCountry('LU');
        $this->get(route('login'))->assertOk();
    }

    public function test_unknown_country_follows_setting(): void
    {
        app(Settings::class)->set('geo_mode', 'allow');
        app(Settings::class)->set('geo_countries', ['LU']);
        $this->fakeCountry(null);

        $this->get(route('login'))->assertOk();

        app(Settings::class)->set('geo_allow_unknown', false);
        $this->get(route('login'))->assertForbidden();
    }

    public function test_ip_allowlist_bypasses_country_filter_for_everyone(): void
    {
        app(Settings::class)->set('geo_mode', 'allow');
        app(Settings::class)->set('geo_countries', ['LU']);
        app(Settings::class)->set('geo_ip_allowlist', ['198.51.100.10', '203.0.113.0/24', '2001:db8::/32']);
        $this->fakeCountry('US');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->get(route('login'))->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])->get(route('login'))->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::1'])->get(route('login'))->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.11'])->get(route('login'))->assertForbidden();
    }

    public function test_country_filter_applies_to_signed_in_admins(): void
    {
        app(Settings::class)->set('geo_mode', 'deny');
        app(Settings::class)->set('geo_countries', ['US']);
        $this->fakeCountry('US');

        $this->actingAs(\App\Models\User::factory()->admin()->create(['mfa_enabled' => false]))
            ->get('/')
            ->assertForbidden();
    }

    public function test_geo_command_manages_settings(): void
    {
        $this->artisan('ticket:geo', ['action' => 'mode', 'value' => 'allow'])->assertSuccessful();
        $this->artisan('ticket:geo', ['action' => 'countries', 'value' => 'lu, be,fr'])->assertSuccessful();
        $this->artisan('ticket:geo', ['action' => 'allow-ip', 'value' => '203.0.113.0/24'])->assertSuccessful();
        $this->artisan('ticket:geo', ['action' => 'allow-ip', 'value' => '10.0.0.1'])->assertSuccessful();
        $this->artisan('ticket:geo', ['action' => 'remove-ip', 'value' => '10.0.0.1'])->assertSuccessful();

        $this->artisan('ticket:geo', ['action' => 'mode', 'value' => 'block'])->assertFailed();
        $this->artisan('ticket:geo', ['action' => 'countries', 'value' => 'LUX'])->assertFailed();
        $this->artisan('ticket:geo', ['action' => 'allow-ip', 'value' => '300.1.1.1'])->assertFailed();
        $this->artisan('ticket:geo', ['action' => 'allow-ip', 'value' => '10.0.0.0/33'])->assertFailed();

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertSame('allow', $settings->get('geo_mode'));
        $this->assertSame(['LU', 'BE', 'FR'], $settings->get('geo_countries'));
        $this->assertSame(['203.0.113.0/24'], $settings->get('geo_ip_allowlist'));
    }

    public function test_health_check_is_never_geo_blocked(): void
    {
        app(Settings::class)->set('geo_mode', 'allow');
        app(Settings::class)->set('geo_countries', []);
        $this->fakeCountry('US');

        $this->get('/up')->assertOk();
    }

    public function test_cors_rejects_unknown_origins_on_the_api(): void
    {
        $response = $this->options('/api/v1/tickets', [], [
            'Origin' => 'https://evil.example',
            'Access-Control-Request-Method' => 'POST',
        ]);

        $this->assertNull($response->headers->get('Access-Control-Allow-Origin'));
    }
}
