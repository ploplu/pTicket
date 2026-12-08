<?php

namespace Tests\Feature\Admin;

use App\Support\GeoIp;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class SettingsTest extends AdminTestCase
{
    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'app_name' => 'Resolvia',
            'timezone' => 'Europe/Luxembourg',
            'maintenance_mode' => '0',
            'mfa_remember_days' => '14',
            'geo_mode' => 'off',
            'geo_countries' => '',
            'geo_ip_allowlist' => '',
            'geo_allow_unknown' => '1',
            'default_queue_id' => (string) $this->general->id,
            'prefilter_spam_target' => 'trash',
            'prefilter_newsletter_target' => (string) $this->billing->id,
        ];
    }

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

    /** @return array<string, mixed> */
    private function portalForm(array $overrides = []): array
    {
        return $overrides + [
            'public_portal' => '1',
            'webform_confirm' => '1',
            'portal_links' => '1',
            'magic_link_days' => '45',
            'captcha_forms' => ['request', 'login'],
            'captcha_level' => 'high',
        ];
    }

    public function test_settings_are_saved(): void
    {
        app(Settings::class)->set('magic_link_days', 12);

        $this->asAdmin()->put(route('admin.settings.update'), $this->form())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings'));

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertSame('Resolvia', $settings->get('app_name'));
        $this->assertSame('Europe/Luxembourg', $settings->get('timezone'));
        $this->assertSame(14, $settings->get('mfa_remember_days'));
        $this->assertSame(12, $settings->get('magic_link_days'), 'portal settings are not touched by this page');
        $this->assertSame((string) $this->billing->id, $settings->get('prefilter_newsletter_target'));
        $this->assertSame($this->general->id, $settings->get('default_queue_id'));

        $this->asAdmin()->get(route('admin.settings'))->assertOk()
            ->assertDontSee(__('admin.settings.webform_confirm'))
            ->assertSee(route('admin.portal.edit'), false);
    }

    public function test_portal_settings_have_their_own_page_in_the_customer_portal_menu(): void
    {
        $this->asAdmin()->get(route('admin.portal.edit'))->assertOk()
            ->assertSee(__('admin.menu.groups.portal'))
            ->assertSee(__('admin.settings.webform_confirm'))
            ->assertSee(__('admin.portal.captcha'))
            ->assertSee(route('admin.languages.index'), false)
            ->assertSee(route('admin.portal-links.index'), false);

        $this->asAdmin()->put(route('admin.portal.update'), $this->portalForm())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.portal.edit'));

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertSame(45, $settings->get('magic_link_days'));
        $this->assertTrue($settings->get('portal_links'));
        $this->assertSame(['request', 'login'], $settings->get('captcha_forms'));
        $this->assertSame('high', $settings->get('captcha_level'));

        // No form ticked switches the captcha off everywhere.
        $form = $this->portalForm();
        unset($form['captcha_forms']);
        $this->asAdmin()->put(route('admin.portal.update'), $form)->assertSessionHasNoErrors();
        $settings->flush();
        $this->assertSame([], $settings->get('captcha_forms'));

        $this->asAdmin()->put(route('admin.portal.update'), $this->portalForm(['captcha_forms' => ['everything'], 'captcha_level' => 'extreme', 'magic_link_days' => '0']))
            ->assertSessionHasErrors(['captcha_forms.0', 'captcha_level', 'magic_link_days']);

        // Like the settings, an agent without the permission cannot open it.
        $this->actingAs($this->operator)->get(route('admin.portal.edit'))->assertForbidden();
    }

    public function test_invalid_values_are_rejected(): void
    {
        $this->asAdmin()->put(route('admin.settings.update'), $this->form([
            'timezone' => 'Mars/Olympus', 'prefilter_spam_target' => '99999', 'geo_countries' => 'LUX', 'geo_ip_allowlist' => '300.1.1.1',
        ]))->assertSessionHasErrors(['timezone', 'prefilter_spam_target']);

        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['geo_mode' => 'deny', 'geo_countries' => 'LUX']))
            ->assertSessionHasErrors('geo_countries');
        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['geo_mode' => 'deny', 'geo_ip_allowlist' => '10.0.0.0/33']))
            ->assertSessionHasErrors('geo_ip_allowlist');
        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['geo_mode' => 'allow']))
            ->assertSessionHasErrors('geo_countries');
    }

    public function test_the_web_form_confirmation_template_must_keep_its_link(): void
    {
        $noLink = \App\Models\NotificationTemplate::create(['name' => 'No link', 'subject' => 'x', 'body' => 'Hello']);
        $confirm = \App\Models\NotificationTemplate::create(['name' => 'Confirm', 'subject' => 'Confirm {{request.topic}}', 'body' => "Click {{request.link}}"]);

        $this->asAdmin()->get(route('admin.portal.edit'))->assertOk()->assertSee(__('admin.settings.webform_template'));
        $this->asAdmin()->put(route('admin.portal.update'), $this->portalForm(['webform_confirm_template' => (string) $noLink->id]))
            ->assertSessionHasErrors('webform_confirm_template');
        $this->asAdmin()->put(route('admin.portal.update'), $this->portalForm(['webform_confirm_template' => (string) $confirm->id]))
            ->assertSessionHasNoErrors();
        $this->assertSame($confirm->id, app(\App\Tickets\WebForm::class)->confirmationTemplate()?->id);

        // While in use, the link cannot be removed and the template cannot be deleted.
        $this->asAdmin()->put(route('admin.templates.update', $confirm), ['name' => 'Confirm', 'subject' => 'x', 'body' => 'No link any more'])
            ->assertSessionHasErrors(['body' => __('admin.templates.needs_link', ['use' => __('admin.templates.slots.webform_confirm_template'), 'placeholder' => '{{request.link}}'])]);

        // The portal mails are chosen the same way, each with its own link.
        $this->asAdmin()->put(route('admin.portal.update'), $this->portalForm(['webform_confirm_template' => (string) $confirm->id, 'portal_login_template' => (string) $confirm->id]))
            ->assertSessionHasErrors(['portal_login_template' => __('admin.settings.template_needs_link', ['placeholder' => '{{login.link}}'])]);
        $this->asAdmin()->delete(route('admin.templates.destroy', $confirm))->assertSessionHasErrors('template');
        $this->asAdmin()->get(route('admin.templates.index'))->assertSee(ucfirst(__('admin.templates.slots.webform_confirm_template')));

        // Its preview uses an example request.
        $this->asAdmin()->get(route('admin.templates.edit', $confirm))->assertOk()
            ->assertSee(__('admin.templates.preview_webform'))->assertSee(route('request.confirm', str_repeat('x', 48)));

        // Back to the built-in mail.
        $this->asAdmin()->put(route('admin.portal.update'), $this->portalForm())->assertSessionHasNoErrors();
        $this->assertNull(app(\App\Tickets\WebForm::class)->confirmationTemplate());
    }

    public function test_a_country_filter_that_would_lock_out_the_admin_is_refused(): void
    {
        $this->fakeCountry('FR');

        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['geo_mode' => 'allow', 'geo_countries' => 'LU, BE']))
            ->assertSessionHasErrors('geo_mode');
        $this->assertNull(app(Settings::class)->get('geo_mode'));

        // Same filter with the admin's address on the allow-list is fine.
        $this->asAdmin()->put(route('admin.settings.update'), $this->form([
            'geo_mode' => 'allow', 'geo_countries' => 'lu be', 'geo_ip_allowlist' => "127.0.0.1\n203.0.113.0/24",
        ]))->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertSame(['LU', 'BE'], $settings->get('geo_countries'));
        $this->assertSame(['127.0.0.1', '203.0.113.0/24'], $settings->get('geo_ip_allowlist'));
    }

    public function test_logo_upload_is_reencoded_and_scaled_and_can_be_removed(): void
    {
        $this->asAdmin()->put(route('admin.settings.update'), $this->form([
            'logo' => UploadedFile::fake()->image('logo.png', 1600, 400),
        ]))->assertSessionHasNoErrors();

        $path = app(Settings::class)->get('logo_path');
        $this->assertSame('branding/logo.png', $path);
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([640, 160], [$width, $height]);

        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['logo' => UploadedFile::fake()->create('logo.png', 10, 'text/html')]))
            ->assertSessionHasErrors('logo');

        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['remove_logo' => '1']))->assertSessionHasNoErrors();
        $this->assertNull(app(Settings::class)->get('logo_path'));
        Storage::disk('local')->assertMissing($path);
    }

    public function test_maintenance_mode_from_the_panel_signs_operators_out(): void
    {
        $this->asAdmin()->put(route('admin.settings.update'), $this->form(['maintenance_mode' => '1']))->assertSessionHasNoErrors();

        $this->actingAs($this->operator)->get(route('home'))->assertRedirect(route('login'));
        $this->asAdmin()->get(route('admin.index'))->assertOk()->assertSee(__('admin.overview.maintenance_on'));
    }

    public function test_overview_warns_about_queues_without_a_mail_account(): void
    {
        $warning = fn (string $queues, int $count) => trans_choice('admin.overview.queue_no_account', $count, ['queues' => $queues]);

        $this->asAdmin()->get(route('admin.index'))->assertOk()->assertSee($warning('"Billing", "General"', 2));

        $account = \App\Models\MailAccount::create(['name' => 'Help', 'email' => 'help@helpdesk.example']);
        $this->general->update(['send_mail_account_id' => $account->id]);
        $this->asAdmin()->get(route('admin.index'))->assertSee($warning('"Billing"', 1));

        $this->billing->update(['send_mail_account_id' => $account->id]);
        $this->asAdmin()->get(route('admin.index'))
            ->assertDontSee(__('admin.overview.queue_no_account'), false)
            ->assertDontSee('no mail account to send from');
    }
}
