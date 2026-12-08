<?php

namespace Tests\Feature\Portal;

use App\Enums\TicketState;
use App\Models\MagicLink;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Notifications\SetPasswordNotification;
use App\Portal\MagicLinks;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;
use Tests\Feature\Tickets\TicketTestCase;

class PortalTest extends TicketTestCase
{
    private function sentTexts(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()
            ->map(fn (SentMessage $m) => $m->getOriginalMessage())
            ->all();
    }

    private function linkUrl(Ticket $ticket): string
    {
        return app(MagicLinks::class)->create($ticket, $ticket->customer);
    }

    private function token(string $url): string
    {
        return basename(parse_url($url, PHP_URL_PATH));
    }

    public function test_replies_to_the_customer_carry_a_magic_link_that_is_never_stored(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example', 'format' => 'html', 'body' => '<p>Hello</p>',
        ]);

        [$email] = $this->sentTexts();
        $this->assertMatchesRegularExpression('#/t/[A-Za-z0-9]{48}#', $email->getTextBody());
        $this->assertMatchesRegularExpression('#href="http://localhost/t/[A-Za-z0-9]{48}"#', $email->getHtmlBody());

        preg_match('#/t/([A-Za-z0-9]{48})#', $email->getTextBody(), $m);
        $article = $ticket->articles()->first();
        $this->assertStringNotContainsString($m[1], $article->body_text.$article->body_html);
        $this->assertSame(hash('sha256', $m[1]), MagicLink::first()->token_hash);
    }

    public function test_portal_link_text_and_login_mail_can_come_from_templates(): void
    {
        $link = \App\Models\NotificationTemplate::create(['name' => 'Link', 'subject' => 'unused', 'body' => "Follow ticket {{ticket.number}} online:\n{{portal.link}}"]);
        $login = \App\Models\NotificationTemplate::create(['name' => 'Login', 'subject' => 'Your login, {{customer.name}}', 'body' => "Choose a password: {{login.link}}\n({{login.minutes}} minutes)"]);
        app(Settings::class)->set('portal_link_template', $link->id);
        app(Settings::class)->set('portal_login_template', $login->id);
        $ticket = $this->ticket();

        // Below the answer, as text and as a clickable link in the HTML part.
        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example', 'format' => 'html', 'body' => '<p>Hello</p>',
        ]);
        [$email] = $this->sentTexts();
        $this->assertMatchesRegularExpression("#Follow ticket {$ticket->number} online:\nhttp://localhost/t/[A-Za-z0-9]{48}$#", $email->getTextBody());
        $this->assertMatchesRegularExpression('#Follow ticket .* online:<br>\s*<a href="http://localhost/t/[A-Za-z0-9]{48}">#', $email->getHtmlBody());
        $this->assertStringNotContainsString(__('portal.mail_link_text', ['url' => '']), $email->getTextBody());

        // The login mail.
        $this->customer->forceFill(['password' => null])->save();
        auth()->logout();
        $this->get($this->linkUrl($ticket));
        $this->post(route('portal.login', $ticket))->assertSessionHas('status');
        $mail = collect($this->sentTexts())->last();
        $this->assertSame('Your login, Carl Customer', $mail->getSubject());
        $this->assertSame('carl@customer.example', $mail->getTo()[0]->getAddress());
        $this->assertMatchesRegularExpression('#^Choose a password: http://localhost/reset-password/\S+\n\(60 minutes\)#', $mail->getTextBody());
    }

    public function test_no_magic_link_for_third_parties(): void
    {
        $ticket = $this->ticket();
        $this->inbound($ticket);

        $this->actingAs($this->operator)->post(route('tickets.forward', $ticket), ['to' => 'partner@example.com', 'format' => 'text']);
        $this->post(route('tickets.reply', $ticket), ['to' => 'partner@example.com', 'bcc' => 'carl@customer.example', 'format' => 'text', 'body' => 'x']);

        foreach ($this->sentTexts() as $email) {
            $this->assertStringNotContainsString('/t/', $email->getTextBody());
        }
        $this->assertSame(0, MagicLink::count());
    }

    public function test_portal_links_can_be_switched_off(): void
    {
        app(Settings::class)->set('portal_links', false);
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'x']);

        $this->assertStringNotContainsString('/t/', $this->sentTexts()[0]->getTextBody());
    }

    public function test_magic_link_opens_only_that_ticket_without_signing_in(): void
    {
        $this->customer->forceFill(['password' => null])->save(); // created on first mail, no login yet
        $ticket = $this->ticket(['subject' => 'Broken printer']);
        $this->inbound($ticket);
        $ticket->articles()->create(['type' => 'note', 'body_text' => 'Customer is difficult']);
        $ticket->articles()->create(['type' => 'phone', 'body_text' => 'Called, sounded annoyed']);
        $other = $this->ticket(['subject' => 'Other request']);

        $this->get($this->linkUrl($ticket))->assertRedirect(route('portal.show', $ticket));
        $this->assertGuest();

        $this->get(route('portal.show', $ticket))
            ->assertOk()
            ->assertSee('Broken printer')
            ->assertSee('My printer is on fire.')
            ->assertDontSee('Customer is difficult')
            ->assertDontSee('Called, sounded annoyed')
            ->assertSee(__('portal.create_login'));

        $this->get(route('portal.show', $other))->assertRedirect(route('login'));
        $this->get(route('portal.index'))->assertRedirect(route('login'));
        $this->get(route('tickets.show', $ticket))->assertRedirect(route('login'));
    }

    public function test_magic_link_visitor_sees_attachments_but_not_from_notes(): void
    {
        Storage::disk('local')->put('attachments/a', 'x');
        Storage::disk('local')->put('attachments/b', 'y');
        $ticket = $this->ticket();
        $public = $this->inbound($ticket)->attachments()->create(['filename' => 'a.txt', 'mime' => 'text/plain', 'size' => 1, 'path' => 'attachments/a']);
        $internal = $ticket->articles()->create(['type' => 'note', 'body_text' => 'n'])
            ->attachments()->create(['filename' => 'b.txt', 'mime' => 'text/plain', 'size' => 1, 'path' => 'attachments/b']);

        $this->get($this->linkUrl($ticket));

        $this->get(route('attachments.show', $public))->assertOk();
        $this->get(route('attachments.show', $internal))->assertNotFound();

        $phone = $ticket->articles()->create(['type' => 'phone', 'is_html' => true, 'body_html' => '<p>call notes</p>']);
        $this->get(route('tickets.articles.body', [$ticket, $phone]))->assertNotFound();
    }

    public function test_invalid_expired_and_deleted_links_are_refused(): void
    {
        $ticket = $this->ticket();
        $url = $this->linkUrl($ticket);

        $this->get('/t/'.str_repeat('a', 48))->assertStatus(410);

        $this->travel(31)->days();
        $this->get($url)->assertStatus(410);
        $this->travelBack();

        $ticket->transitionTo(TicketStatus::forState(TicketState::Deleted));
        $this->get($this->linkUrl($ticket))->assertStatus(410);
    }

    public function test_link_stops_working_if_the_ticket_changes_customer(): void
    {
        $ticket = $this->ticket();
        $url = $this->linkUrl($ticket);
        $ticket->update(['customer_id' => User::factory()->create()->id]);

        $this->get($url)->assertStatus(410);
    }

    public function test_customer_reply_reopens_a_closed_ticket(): void
    {
        $ticket = $this->ticket([], TicketState::Closed);
        $this->get($this->linkUrl($ticket));

        $this->post(route('portal.reply', $ticket), [
            'body' => 'It broke again.',
            'attachments' => [UploadedFile::fake()->create('photo.jpg', 20, 'image/jpeg')],
        ])->assertRedirect(route('portal.show', $ticket));

        $article = $ticket->articles()->latest('id')->first();
        $this->assertSame('inbound', $article->type);
        $this->assertSame($this->customer->id, $article->author_id);
        $this->assertSame('It broke again.', $article->body_text);
        $this->assertSame('photo.jpg', $article->attachments->first()->filename);
        $this->assertSame(TicketState::Open, $ticket->fresh()->state());
    }

    public function test_create_login_mails_the_customer_and_password_can_be_set(): void
    {
        Notification::fake();
        $this->customer->forceFill(['password' => null, 'mfa_enabled' => false])->save();
        $ticket = $this->ticket();
        $this->get($this->linkUrl($ticket));

        $this->post(route('portal.login', $ticket))->assertSessionHas('status');

        $token = null;
        Notification::assertSentTo($this->customer, SetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->post(route('password.update'), [
            'token' => $token, 'email' => $this->customer->email,
            'password' => 'CustomerPass123', 'password_confirmation' => 'CustomerPass123',
        ])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('CustomerPass123', $this->customer->fresh()->password));

        $this->post(route('login.store'), ['email' => $this->customer->email, 'password' => 'CustomerPass123'])
            ->assertRedirect(route('home'));
        $this->get(route('home'))->assertRedirect(route('portal.index'));
    }

    public function test_signed_in_customer_sees_only_own_non_deleted_tickets(): void
    {
        $this->ticket(['subject' => 'Mine active']);
        $this->ticket(['subject' => 'Mine deleted'], TicketState::Deleted);
        $foreign = $this->ticket(['subject' => 'Someone else', 'customer_id' => User::factory()->create()->id]);

        $this->actingAs($this->customer)->get(route('portal.index'))
            ->assertOk()
            ->assertSee('Mine active')
            ->assertDontSee('Mine deleted')
            ->assertDontSee('Someone else');

        $this->get(route('portal.show', $foreign))->assertNotFound();
        $this->get(route('tickets.index'))->assertForbidden();
    }

    public function test_staff_are_redirected_to_the_staff_view(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->get(route('portal.show', $ticket))->assertRedirect(route('tickets.show', $ticket));
    }

    public function test_maintenance_mode_blocks_magic_links(): void
    {
        $ticket = $this->ticket();
        $url = $this->linkUrl($ticket);
        app(Settings::class)->set('maintenance_mode', true);

        $this->get($url)->assertStatus(503);
    }
}
