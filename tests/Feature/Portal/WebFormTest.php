<?php

namespace Tests\Feature\Portal;

use App\Enums\TicketState;
use App\Enums\UserClassification;
use App\Events\TicketCreated;
use App\Http\Controllers\PublicRequestController;
use App\Mail\WebRequestConfirmation;
use App\Models\Theme;
use App\Models\Ticket;
use App\Models\User;
use App\Models\WebRequest;
use App\Support\Settings;
use App\Tickets\WebForm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Tickets\TicketTestCase;

class WebFormTest extends TicketTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('webform-ip:127.0.0.1');

        // Topics offered on the portal.
        $this->general->update(['portal_enabled' => true, 'description' => 'Questions about using the app']);
        $this->billing->update(['portal_enabled' => true, 'description' => 'Invoices and payments']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Wendy Web', 'email' => 'Wendy@Example.org', 'queue_id' => (string) $this->billing->id,
            'body' => "Cannot download my invoice\nThe link shows an error.", 'started' => Crypt::encryptString((string) (time() - 20)),
        ];
    }

    private function confirmationUrl(): string
    {
        $url = null;
        Mail::assertSent(WebRequestConfirmation::class, function (WebRequestConfirmation $mail) use (&$url) {
            $url = $mail->url;

            return true;
        });

        return $url;
    }

    public function test_landing_page_offers_the_portal_topics_and_sign_in_to_guests(): void
    {
        \App\Models\Queue::create(['name' => 'Internal only']);

        $this->get('/')->assertOk()
            ->assertSee(__('landing.form_title'))
            ->assertSee('<select id="queue_id" name="queue_id"', false)
            ->assertSee('<option value="'.$this->billing->id.'"', false)
            ->assertSee('data-show-when="queue_id='.$this->billing->id.'"', false)
            ->assertSee('Invoices and payments')
            ->assertDontSee('Internal only')
            ->assertSee(route('login'), false)
            ->assertSee('name="website"', false);

        $this->actingAs($this->operator)->get('/')->assertOk()->assertViewIs('home');
    }

    public function test_without_portal_topics_the_form_is_hidden(): void
    {
        \App\Models\Queue::query()->update(['portal_enabled' => false]);

        $this->get('/')->assertOk()->assertDontSee(route('request.store'), false)->assertSee(route('login'), false);
        $this->post(route('request.store'), $this->form())->assertNotFound();
    }

    public function test_switching_the_public_portal_off_sends_visitors_to_sign_in(): void
    {
        app(Settings::class)->set('public_portal', false);

        $this->get('/')->assertRedirect(route('login'));
        $this->post(route('request.store'), $this->form())->assertNotFound();
        $this->get(route('request.confirm', 'any-token'))->assertNotFound();
        $this->actingAs($this->operator)->get('/')->assertOk()->assertViewIs('home');
    }

    public function test_the_confirmation_mail_can_come_from_a_template(): void
    {
        $template = \App\Models\NotificationTemplate::create([
            'name' => 'Confirm',
            'subject' => 'Confirm your {{request.topic}} request',
            'body' => "Hi {{request.name}} ({{request.email}}),\nyou wrote:\n{{request.text}}\n\nConfirm: {{request.link}}\nValid {{request.hours}} h. {{ticket.number}}",
        ]);
        app(Settings::class)->set(WebForm::CONFIRM_TEMPLATE, $template->id);

        $this->post(route('request.store'), $this->form())->assertSessionHasNoErrors();

        Mail::assertNotSent(WebRequestConfirmation::class);
        $url = null;
        Mail::assertSent(\App\Mail\RuleMail::class, function (\App\Mail\RuleMail $mail) use (&$url) {
            preg_match('/Confirm: (\S+)/', $mail->body, $m);
            $url = $m[1] ?? null;

            return $mail->hasTo('wendy@example.org')
                && $mail->mailSubject === 'Confirm your Billing request'
                && str_starts_with($mail->body, "Hi Wendy Web (wendy@example.org),\nyou wrote:\nCannot download my invoice\nThe link shows an error.")
                && str_ends_with($mail->body, 'Valid 24 h. '); // no ticket yet: ticket placeholders are empty
        });

        $this->post($url)->assertRedirect();
        $this->assertSame('web', Ticket::sole()->source);

        // A template that lost its link is ignored: the built-in mail goes out instead.
        $template->update(['body' => 'oops']);
        $this->post(route('request.store'), $this->form(['email' => 'other@example.org']))->assertSessionHasNoErrors();
        Mail::assertSent(WebRequestConfirmation::class, fn ($mail) => $mail->hasTo('other@example.org'));
    }

    public function test_request_becomes_a_ticket_in_the_chosen_topic_after_confirmation(): void
    {
        Event::fake([TicketCreated::class]);

        $this->post(route('request.store'), $this->form())
            ->assertRedirect(route('home'))
            ->assertSessionHas('request_status', __('landing.check_mail', ['email' => 'wendy@example.org']));

        Mail::assertSent(WebRequestConfirmation::class, fn ($mail) => $mail->hasTo('wendy@example.org') && $mail->topic === 'Billing');
        $this->assertSame(0, Ticket::count());
        $this->assertStringNotContainsString(WebRequest::sole()->token_hash, $this->confirmationUrl());

        // Opening the link (or a mail scanner following it) changes nothing.
        $this->get($this->confirmationUrl())->assertOk()->assertSee(__('landing.confirm_button'))->assertSee('Billing');
        $this->assertSame(0, Ticket::count());

        $response = $this->post($this->confirmationUrl());
        $ticket = Ticket::sole();
        $response->assertRedirect(route('portal.show', $ticket));

        $this->assertSame('web', $ticket->source);
        $this->assertSame($this->billing->id, $ticket->queue_id);
        $this->assertSame('Billing – Cannot download my invoice', $ticket->subject);
        $this->assertSame(TicketState::New, $ticket->state());
        $this->assertSame('wendy@example.org', $ticket->customer->email);
        $this->assertSame('en', $ticket->customer->locale);
        $this->assertStringContainsString('shows an error', $ticket->articles()->sole()->body_text);
        Event::assertDispatched(TicketCreated::class, fn ($e) => $e->ticket->is($ticket));

        $this->get(route('portal.show', $ticket))->assertOk()->assertSee('Cannot download my invoice');

        // The link works once.
        $this->post($this->confirmationUrl())->assertRedirect();
        $this->assertSame(1, Ticket::count());
        $this->get($this->confirmationUrl())->assertSee(__('landing.link_invalid_title'));
    }

    public function test_only_offered_topics_are_accepted(): void
    {
        $hidden = \App\Models\Queue::create(['name' => 'Internal only']);

        $this->post(route('request.store'), $this->form(['queue_id' => (string) $hidden->id]))->assertSessionHasErrors('queue_id');
        $this->post(route('request.store'), $this->form(['queue_id' => '']))->assertSessionHasErrors('queue_id');
        Mail::assertNothingSent();
    }

    public function test_bots_are_turned_away(): void
    {
        $this->post(route('request.store'), $this->form(['website' => 'http://spam.example']))->assertSessionHas('request_status');
        Mail::assertNothingSent();
        $this->assertSame(0, WebRequest::count());

        $this->post(route('request.store'), $this->form(['started' => Crypt::encryptString((string) time())]))
            ->assertSessionHasErrors(['form' => __('landing.too_fast')]);
        $this->post(route('request.store'), $this->form(['started' => 'forged']))->assertSessionHasErrors('form');
        Mail::assertNothingSent();
    }

    public function test_requests_are_rate_limited_per_address_and_ip(): void
    {
        foreach (range(1, PublicRequestController::PER_EMAIL_HOUR) as $i) {
            $this->post(route('request.store'), $this->form(['body' => "Try {$i}"]))->assertSessionHasNoErrors();
        }

        $this->post(route('request.store'), $this->form(['body' => 'One too many']))->assertSessionHasErrors('form');
        $this->post(route('request.store'), $this->form(['email' => 'other@example.org']))->assertSessionHasNoErrors();
        $this->post(route('request.store'), $this->form(['email' => 'third@example.org']))->assertSessionHasNoErrors();
        $this->post(route('request.store'), $this->form(['email' => 'fourth@example.org']))->assertSessionHasErrors('form');

        Mail::assertSentCount(PublicRequestController::PER_IP_HOUR);
    }

    public function test_without_confirmation_the_ticket_is_created_at_once_but_not_shown(): void
    {
        app(Settings::class)->set('webform_confirm', false);

        $this->post(route('request.store'), $this->form())->assertRedirect(route('home'));

        $ticket = Ticket::sole();
        Mail::assertNothingSent();
        $this->assertSame($this->billing->id, $ticket->queue_id);
        $this->get('/')->assertSee($ticket->number);
        $this->get(route('portal.show', $ticket))->assertRedirect(route('login'));
    }

    public function test_senders_classified_as_spam_are_dropped_quietly(): void
    {
        User::factory()->create(['email' => 'wendy@example.org', 'classification' => UserClassification::Spam]);
        app(Settings::class)->set('webform_confirm', false);

        $this->post(route('request.store'), $this->form())->assertSessionHas('request_status', __('landing.received'));
        $this->assertSame(0, Ticket::count());
    }

    public function test_a_topic_withdrawn_before_confirmation_falls_back_to_one_still_offered(): void
    {
        $this->post(route('request.store'), $this->form());
        $this->billing->update(['portal_enabled' => false]);
        $this->billing->delete();

        $this->post($this->confirmationUrl());
        $this->assertSame($this->general->id, Ticket::sole()->queue_id);
    }

    public function test_unconfirmed_requests_expire_and_are_pruned(): void
    {
        $this->post(route('request.store'), $this->form());
        $url = $this->confirmationUrl();

        Carbon::setTestNow(now()->addHours(WebForm::CONFIRM_HOURS + 1));
        $this->post($url)->assertRedirect();
        $this->assertSame(0, Ticket::count());
        $this->assertSame(1, app(WebForm::class)->prune());
    }

    public function test_a_failing_mail_server_is_reported_and_leaves_nothing_behind(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused'));

        $this->post(route('request.store'), $this->form())->assertSessionHasErrors(['form' => __('landing.mail_failed')]);
        $this->assertSame(0, WebRequest::count());
    }

    public function test_portal_settings_and_their_warnings(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);

        $this->actingAs($admin)->get(route('admin.portal.edit'))
            ->assertSee(__('admin.settings.webform'))
            ->assertSee(__('admin.settings.webform_no_account', ['queue' => 'Billing']))
            ->assertSee(route('admin.queues.edit', $this->general), false);

        $ocean = Theme::where('slug', 'ocean')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.portal.update'), [
            'magic_link_days' => 30, 'captcha_level' => 'medium',
            'public_portal' => '1', 'portal_theme_id' => (string) $ocean->id, 'webform_confirm' => '1',
        ])->assertSessionHasNoErrors();

        $this->assertSame($ocean->id, (int) app(Settings::class)->get('portal_theme_id'));
    }

    public function test_the_portal_theme_applies_to_visitors_and_customers_but_not_staff(): void
    {
        $ocean = Theme::where('slug', 'ocean')->firstOrFail();
        app(Settings::class)->set('portal_theme_id', $ocean->id);
        $branding = app(\App\Support\Branding::class);

        $this->assertSame($ocean->id, $branding->theme(null)->id);
        $this->assertSame($ocean->id, $branding->theme($this->customer)->id);
        $this->assertSame(Theme::default()->id, $branding->theme($this->operator)->id);

        $midnight = Theme::where('slug', 'midnight-purple')->firstOrFail();
        $this->customer->forceFill(['theme_id' => $midnight->id])->save();
        $this->assertSame($midnight->id, $branding->theme($this->customer->fresh())->id, 'an own choice wins');

        $this->get(route('theme.css'))->assertOk()->assertSee($ocean->stylesheet(), false);
    }
}
