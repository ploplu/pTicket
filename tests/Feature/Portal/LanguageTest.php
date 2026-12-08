<?php

namespace Tests\Feature\Portal;

use App\Models\MagicLink;
use App\Models\Translation;
use App\Models\User;
use App\Support\Settings;
use App\Support\Translations;
use Tests\Feature\Tickets\TicketTestCase;

class LanguageTest extends TicketTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->general->update(['portal_enabled' => true, 'description' => 'Everything else']);
    }

    private function addFrench(): void
    {
        $this->actingAs($this->admin)->post(route('admin.languages.store'), ['code' => 'fr', 'name' => 'Français'])
            ->assertRedirect(route('admin.languages.edit', 'fr'));
        $this->post(route('logout'));
    }

    private function translate(string $locale, string $group, array $texts): \Illuminate\Testing\TestResponse
    {
        $fields = [];
        foreach ($texts as $key => $value) {
            $fields[str_replace('.', '~', $key)] = $value;
        }

        return $this->actingAs($this->admin)->put(route('admin.languages.update', [$locale, $group]), ['t' => $fields]);
    }

    public function test_admins_add_languages_and_visitors_switch_to_them(): void
    {
        $this->addFrench();

        $this->translate('fr', 'landing', [
            'form_title' => 'Ouvrir une demande',
            'heading' => 'Support :name',
        ])->assertSessionHasNoErrors();
        $this->translate('fr', 'content', [
            "queue.{$this->general->id}.name" => 'Général',
            "queue.{$this->general->id}.description" => 'Tout le reste',
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));

        // English stays the default; the menu offers French.
        $this->get('/')->assertOk()->assertSee('Raise a request')->assertSee('<option value="fr"', false);

        $this->get('/?lang=fr')->assertOk()
            ->assertSee('<html lang="fr">', false)
            ->assertSee('Ouvrir une demande')
            ->assertSee('Général')->assertSee('Tout le reste')
            // Not translated yet: English.
            ->assertSee(__('landing.signin_title', [], 'en'));

        // Remembered for the session.
        $this->get('/')->assertSee('Ouvrir une demande');
    }

    public function test_browser_language_and_default_are_used_when_nothing_was_chosen(): void
    {
        $this->addFrench();
        $this->translate('fr', 'landing', ['form_title' => 'Ouvrir une demande']);
        $this->post(route('logout'));

        $this->withHeader('Accept-Language', 'fr-LU,fr;q=0.9,en;q=0.5')->get('/')->assertSee('Ouvrir une demande');

        $this->flushSession();
        app(Settings::class)->set('portal_default_locale', 'fr');
        $this->withHeader('Accept-Language', 'de-DE')->get('/')->assertSee('Ouvrir une demande');
    }

    public function test_the_default_language_is_set_on_the_portal_settings_page_and_can_override_the_browser(): void
    {
        $this->addFrench();
        $this->translate('fr', 'landing', ['form_title' => 'Ouvrir une demande']);

        $this->actingAs($this->admin)->get(route('admin.portal.edit'))->assertOk()
            ->assertSee(__('admin.portal.default_locale'))
            ->assertSee('<option value="fr"', false);

        $form = ['magic_link_days' => 30, 'captcha_level' => 'medium', 'public_portal' => '1', 'portal_default_locale' => 'fr', 'portal_browser_locale' => '1'];
        $this->actingAs($this->admin)->put(route('admin.portal.update'), $form)->assertSessionHasNoErrors();
        $this->assertSame('fr', app(Translations::class)->defaultLocale());
        $this->actingAs($this->admin)->put(route('admin.portal.update'), ['portal_default_locale' => 'xx'] + $form)->assertSessionHasErrors('portal_default_locale');
        $this->post(route('logout'));

        // With the browser language on, an English browser still gets English ...
        $this->withHeader('Accept-Language', 'en-GB')->get('/')->assertSee('Raise a request');

        // ... with it off, everyone starts in the default language.
        $this->actingAs($this->admin)->put(route('admin.portal.update'), ['portal_browser_locale' => '0'] + $form)->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->flushSession();
        $this->withHeader('Accept-Language', 'en-GB')->get('/')->assertSee('Ouvrir une demande');

        // A visitor's own choice still wins.
        $this->get('/?lang=en')->assertSee('Raise a request');
    }

    public function test_translations_must_keep_their_placeholders(): void
    {
        $this->addFrench();

        $this->translate('fr', 'landing', ['check_mail' => 'Nous avons envoyé un lien.'])
            ->assertSessionHasErrors('t.check_mail');
        $this->assertSame(0, Translation::count());

        $this->translate('fr', 'landing', ['check_mail' => 'Nous avons envoyé un lien à :email.'])->assertSessionHasNoErrors();
        $this->assertSame('Nous avons envoyé un lien à x@example.org.', __('landing.check_mail', ['email' => 'x@example.org'], 'fr'));

        // Emptying a field goes back to English.
        $this->translate('fr', 'landing', ['check_mail' => '']);
        $this->assertSame(__('landing.check_mail', ['email' => 'x'], 'en'), __('landing.check_mail', ['email' => 'x'], 'fr'));
    }

    public function test_english_texts_can_be_reworded(): void
    {
        $this->translate('en', 'landing', ['form_title' => 'Ask us anything'])->assertSessionHasNoErrors();
        $this->post(route('logout'));

        $this->get('/')->assertSee('Ask us anything')->assertDontSee('Raise a request');
    }

    public function test_customers_keep_their_language_and_get_mails_in_it(): void
    {
        $this->addFrench();
        $this->translate('fr', 'portal', ['mail_link_text' => 'Voir la demande en ligne : :url']);
        $this->translate('fr', 'content', ['status.'.\App\Models\TicketStatus::forState(\App\Enums\TicketState::New)->id.'.name' => 'Nouveau']);
        $this->post(route('logout'));

        $ticket = $this->ticket(['subject' => 'Imprimante']);
        $this->customer->forceFill(['password' => 'CorrectHorse42', 'mfa_enabled' => false])->save();

        // A customer choosing French keeps it on their account.
        $this->actingAs($this->customer)->get(route('portal.index', ['lang' => 'fr']))->assertOk()->assertSee('Nouveau');
        $this->assertSame('fr', $this->customer->fresh()->locale);
        $this->assertSame('fr', $this->customer->fresh()->preferredLocale());

        // The portal link in replies follows the customer's language.
        $this->flushSession(); // switching users: auth.session would sign the operator out
        $this->inbound($ticket);
        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Bonjour'])
            ->assertSessionHasNoErrors();
        $sent = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertStringContainsString('Voir la demande en ligne : ', $sent->getTextBody());

        // Staff stay in English, whatever they ask for.
        $this->actingAs($this->operator)->get(route('tickets.show', ['ticket' => $ticket, 'lang' => 'fr']))
            ->assertSee('<html lang="en">', false)->assertDontSee('<option value="fr"', false);
        $this->assertNull($this->operator->preferredLocale());
    }

    public function test_removing_a_language_removes_its_texts(): void
    {
        $this->addFrench();
        $this->translate('fr', 'landing', ['form_title' => 'Ouvrir une demande']);
        app(Settings::class)->set('portal_default_locale', 'fr');

        $this->actingAs($this->admin)->get(route('admin.languages.index'))->assertOk()->assertSee('Français');
        $this->actingAs($this->admin)->delete(route('admin.languages.destroy', 'fr'))->assertRedirect();

        $this->assertSame(0, Translation::count());
        $this->assertSame('en', app(Translations::class)->defaultLocale());
        $this->assertArrayNotHasKey('fr', app(Translations::class)->locales());
        $this->actingAs($this->admin)->delete(route('admin.languages.destroy', 'en'))->assertNotFound();
    }

    public function test_language_codes_are_validated_and_only_admins_get_in(): void
    {
        $this->actingAs($this->admin)->post(route('admin.languages.store'), ['code' => 'FR!', 'name' => 'x'])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post(route('admin.languages.store'), ['code' => 'en', 'name' => 'English'])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post(route('admin.languages.store'), ['code' => 'pt_BR', 'name' => 'Português'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('admin.languages.edit', 'pt_BR'))->assertOk()->assertSee('Everything else');

        $this->actingAs($this->operator)->get(route('admin.languages.index'))->assertForbidden();
    }

    public function test_queue_descriptions_and_portal_flag_are_edited_on_the_queue(): void
    {
        $this->actingAs($this->admin)->put(route('admin.queues.update', $this->billing), [
            'name' => 'Billing', 'position' => '1', 'description' => '  Invoices, refunds and payment methods. ', 'portal_enabled' => '1',
        ])->assertSessionHasNoErrors();

        $billing = $this->billing->fresh();
        $this->assertSame('Invoices, refunds and payment methods.', $billing->description);
        $this->assertTrue($billing->portal_enabled);
        $this->actingAs($this->admin)->get(route('admin.queues.index'))->assertSee('Invoices, refunds and payment methods.')->assertSee(__('admin.queues.portal_badge'));

        $this->actingAs($this->admin)->put(route('admin.queues.update', $this->billing), ['name' => 'Billing', 'position' => '1', 'description' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->billing->fresh()->description);
        $this->assertFalse($this->billing->fresh()->portal_enabled);
    }

    public function test_changing_a_language_code_moves_everything_along(): void
    {
        $this->actingAs($this->admin)->post(route('admin.languages.store'), ['code' => 'lu', 'name' => 'Letzebuergesch']);
        $this->translate('lu', 'landing', ['form_title' => 'Eng Ufro stellen']);
        app(Settings::class)->set('portal_default_locale', 'lu');
        $this->customer->forceFill(['locale' => 'lu'])->save();

        $this->actingAs($this->admin)->patch(route('admin.languages.rename', 'lu'), ['code' => 'lb', 'name' => 'Lëtzebuergesch'])
            ->assertRedirect(route('admin.languages.edit', 'lb'));

        $translations = app(Translations::class);
        $this->assertSame(['en' => 'English', 'lb' => 'Lëtzebuergesch'], $translations->locales());
        $this->assertSame('lb', $translations->defaultLocale());
        $this->assertSame('lb', $this->customer->fresh()->locale);
        $this->assertSame(0, Translation::where('locale', 'lu')->count());
        $this->assertSame('Eng Ufro stellen', __('landing.form_title', [], 'lb'));

        // Browsers announcing Luxembourgish now match.
        $this->post(route('logout'));
        $this->withHeader('Accept-Language', 'lb-LU')->get('/')->assertSee('<html lang="lb">', false)->assertSee('Eng Ufro stellen');

        // Codes must stay valid and unique; English cannot be renamed.
        $this->actingAs($this->admin)->patch(route('admin.languages.rename', 'lb'), ['code' => 'en', 'name' => 'x'])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->patch(route('admin.languages.rename', 'lb'), ['code' => 'L B', 'name' => 'x'])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->patch(route('admin.languages.rename', 'en'), ['code' => 'xx', 'name' => 'x'])->assertNotFound();
    }

    public function test_customers_choose_their_language_in_the_profile(): void
    {
        $this->addFrench();
        $this->translate('fr', 'account', ['language' => 'Langue']);
        $this->post(route('logout'));
        $this->customer->forceFill(['password' => 'CorrectHorse42', 'mfa_enabled' => false])->save();

        $this->actingAs($this->customer)->get(route('account.appearance'))
            ->assertOk()->assertSee('name="locale"', false)->assertSee(__('account.language_auto'));

        // A menu pick is overridden by the profile choice.
        $this->actingAs($this->customer)->get('/portal?lang=en');
        $this->actingAs($this->customer)->put(route('account.appearance.update'), ['theme_id' => '', 'locale' => 'fr'])
            ->assertSessionHasNoErrors();
        $this->assertSame('fr', $this->customer->fresh()->locale);
        $this->actingAs($this->customer)->get(route('account.appearance'))->assertSee('<html lang="fr">', false)->assertSee('Langue');

        // "Automatic" clears it; unknown languages are refused.
        $this->actingAs($this->customer)->put(route('account.appearance.update'), ['theme_id' => '', 'locale' => '']);
        $this->assertNull($this->customer->fresh()->locale);
        $this->actingAs($this->customer)->put(route('account.appearance.update'), ['locale' => 'xx'])->assertSessionHasErrors('locale');

        // Staff are not offered a language, and cannot set one.
        $this->flushSession();
        $this->actingAs($this->operator)->get(route('account.appearance'))->assertOk()->assertDontSee('name="locale"', false);
        $this->actingAs($this->operator)->put(route('account.appearance.update'), ['theme_id' => '', 'locale' => 'fr']);
        $this->assertNull($this->operator->fresh()->locale);
    }
}
