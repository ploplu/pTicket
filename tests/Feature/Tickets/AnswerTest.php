<?php

namespace Tests\Feature\Tickets;

use App\Enums\TicketState;
use App\Mail\OAuth\OAuthTokens;
use App\Mail\Outbound\OutboundMailer;
use App\Models\MailAccount;
use App\Models\Signature;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;

class AnswerTest extends TicketTestCase
{
    /**
     * @return list<Email>
     */
    private function sentEmails(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()
            ->map(fn (SentMessage $m) => $m->getOriginalMessage())
            ->all();
    }

    public function test_reply_is_sent_threaded_with_signature_and_opens_the_ticket(): void
    {
        $signature = Signature::create(['name' => 'Default', 'body' => "Kind regards,\n{{agent.name}}\n{{queue.name}} team\n{{agent.team}} · {{agent.phone}}"]);
        $this->operator->forceFill(['team' => 'IT Support', 'phone' => '+352 12 34 56'])->save();
        $this->general->update(['signature_id' => $signature->id]);
        $ticket = $this->ticket(['subject' => 'Printer on fire']);
        $inbound = $this->inbound($ticket);

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example, boss@customer.example',
            'cc' => 'audit@customer.example',
            'subject' => 'RE: Printer on fire',
            'format' => 'text',
            'body' => 'Please unplug it.',
            'quote' => '1',
            'attachments' => [UploadedFile::fake()->create('manual.pdf', 12, 'application/pdf')],
        ])->assertRedirect(route('tickets.show', $ticket))->assertSessionHasNoErrors();

        $article = $ticket->articles()->where('type', 'outbound')->firstOrFail();
        $this->assertSame('sent', $article->send_status);
        $this->assertStringContainsString('Please unplug it.', $article->body_text);
        $this->assertStringContainsString("Kind regards,\nOlivia Operator\nGeneral team\nIT Support · +352 12 34 56", $article->body_text);
        $this->assertStringContainsString('> My printer is on fire.', $article->body_text);

        [$email] = $this->sentEmails();
        $this->assertSame("RE: Printer on fire [#{$ticket->number}]", $email->getSubject());
        $this->assertSame(['carl@customer.example', 'boss@customer.example'], array_map(fn ($a) => $a->getAddress(), $email->getTo()));
        $this->assertSame('audit@customer.example', $email->getCc()[0]->getAddress());
        $this->assertSame('<'.$inbound->message_id.'>', $email->getHeaders()->get('In-Reply-To')->getBodyAsString());
        $this->assertSame('<'.$article->message_id.'>', $email->getHeaders()->get('Message-ID')->getBodyAsString());
        $this->assertSame('manual.pdf', $email->getAttachments()[0]->getFilename());
        $this->assertNull($email->getHtmlBody());

        $ticket->refresh();
        $this->assertSame(TicketState::Open, $ticket->state());
        $this->assertSame($this->operator->id, $ticket->owner_id);
        $this->assertNotNull($ticket->first_response_at);
        $this->assertContains('replied', $ticket->history->pluck('action')->all());
    }

    public function test_html_signature_is_added_to_html_and_plain_replies(): void
    {
        $signature = Signature::create(['name' => 'Formatted', 'format' => 'html',
            'body' => '<p><b>{{agent.name}}</b> · {{agent.team}}<br><a href="{{ticket.url}}">Your ticket</a></p>']);
        $this->operator->forceFill(['team' => '<R&D>'])->save();
        $this->general->update(['signature_id' => $signature->id]);
        $ticket = $this->ticket(['subject' => 'Printer on fire']);
        $this->inbound($ticket);
        $this->actingAs($this->operator);

        $this->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'html', 'body' => '<p>Please unplug it.</p>'])
            ->assertSessionHasNoErrors();
        $html = $ticket->articles()->where('type', 'outbound')->reorder('id', 'desc')->firstOrFail();
        $this->assertStringContainsString('<b>Olivia Operator</b> · &lt;R&amp;D&gt;', $html->body_html); // values are escaped
        $this->assertStringContainsString('href="'.route('tickets.show', $ticket).'"', $html->body_html);
        $this->assertStringContainsString("Olivia Operator · <R&D>\nYour ticket", $html->body_text);

        $this->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Plain answer.'])
            ->assertSessionHasNoErrors();
        $text = $ticket->articles()->where('type', 'outbound')->reorder('id', 'desc')->firstOrFail();
        $this->assertNull($text->body_html);
        $this->assertStringContainsString("Plain answer.\n\nOlivia Operator · <R&D>\nYour ticket", $text->body_text);
    }

    public function test_agents_pick_a_signature_with_the_queue_signature_as_default(): void
    {
        $queueSignature = Signature::create(['name' => 'Support team', 'body' => 'Your support team']);
        $personal = Signature::create(['name' => 'Personal', 'body' => 'Cheers, {{agent.name}}']);
        $this->general->update(['signature_id' => $queueSignature->id]);
        $ticket = $this->ticket(['subject' => 'Printer on fire']);
        $this->inbound($ticket);
        $this->actingAs($this->operator);

        $this->get(route('tickets.show', $ticket))->assertOk()
            ->assertSee('<option value="'.$queueSignature->id.'" selected>', false)
            ->assertSee(__('tickets.signature_queue_default'));

        $latest = fn () => $ticket->articles()->where('type', 'outbound')->reorder('id', 'desc')->firstOrFail()->body_text;
        $reply = fn (array $extra) => $this->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Answer.'] + $extra);

        $reply(['signature_id' => $personal->id])->assertSessionHasNoErrors();
        $this->assertSame("Answer.\n\nCheers, Olivia Operator", $latest());

        $reply(['signature_id' => '0'])->assertSessionHasNoErrors();
        $this->assertSame('Answer.', $latest());

        $reply([])->assertSessionHasNoErrors(); // No choice sent (e.g. the API): the queue's signature.
        $this->assertSame("Answer.\n\nYour support team", $latest());

        $reply(['signature_id' => 999])->assertSessionHasErrors('signature_id');

        $this->post(route('tickets.forward', $ticket), ['to' => 'boss@customer.example', 'format' => 'text', 'body' => 'FYI', 'signature_id' => $personal->id])
            ->assertSessionHasNoErrors();
        $this->assertStringStartsWith("FYI\n\nCheers, Olivia Operator", $latest());
    }

    public function test_queue_mail_headers_are_validated_and_added_to_replies(): void
    {
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $form = fn (string $headers) => $this->actingAs($admin)->put(route('admin.queues.update', $this->general), [
            'name' => 'General', 'position' => '0', 'mail_headers' => $headers, 'groups' => $this->general->groups()->pluck('groups.id')->all(),
        ]);

        // Structural and malformed headers are refused, nothing is stored.
        $form("X-Ok: yes\nReply-To: evil@example.org")->assertSessionHasErrors('mail_headers');
        $form('Content-Type: text/html')->assertSessionHasErrors('mail_headers');
        $form('no colon here')->assertSessionHasErrors('mail_headers');
        $form('Bad Name: x')->assertSessionHasErrors('mail_headers');
        $this->assertNull($this->general->fresh()->mail_headers);

        $form("X-Department: Support\r\n\r\n  X-Helpdesk-Ref: {{ticket.number}} / {{agent.name}}  ")->assertSessionHasNoErrors();
        $this->assertSame([
            ['name' => 'X-Department', 'value' => 'Support'],
            ['name' => 'X-Helpdesk-Ref', 'value' => '{{ticket.number}} / {{agent.name}}'],
        ], $this->general->fresh()->mail_headers);
        $this->actingAs($admin)->get(route('admin.queues.edit', $this->general))->assertSee('X-Helpdesk-Ref: {{ticket.number}} / {{agent.name}}');

        $this->flushSession();
        $ticket = $this->ticket(['subject' => 'Headers']);
        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Hi'])
            ->assertSessionHasNoErrors();

        [$email] = $this->sentEmails();
        $this->assertSame('Support', $email->getHeaders()->get('X-Department')->getBodyAsString());
        $this->assertSame("{$ticket->number} / Olivia Operator", $email->getHeaders()->get('X-Helpdesk-Ref')->getBodyAsString());
        $this->assertSame($ticket->number, $email->getHeaders()->get('X-Ticket-Number')->getBodyAsString());

        // Removing the text removes the headers.
        $form('')->assertSessionHasNoErrors();
        $this->assertNull($this->general->fresh()->mail_headers);
    }

    public function test_sub_queues_inherit_mail_headers_and_can_replace_them(): void
    {
        $this->general->update(['mail_headers' => [
            ['name' => 'X-Department', 'value' => 'Support'],
            ['name' => 'X-Brand', 'value' => 'Acme'],
        ]]);
        $printers = \App\Models\Queue::create(['name' => 'Printers', 'parent_id' => $this->general->id]);
        $lasers = \App\Models\Queue::create(['name' => 'Lasers', 'parent_id' => $printers->id, 'mail_headers' => [
            ['name' => 'x-department', 'value' => 'Hardware {{queue.name}}'],
        ]]);

        $this->assertSame(
            ['X-Department: Support (General)', 'X-Brand: Acme (General)'],
            array_map(fn ($h) => "{$h['name']}: {$h['value']} ({$h['queue']})", $printers->effectiveMailHeaders()),
        );

        $ticket = $this->ticket(['queue_id' => $lasers->id]);
        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Hi'])
            ->assertSessionHasNoErrors();

        [$email] = $this->sentEmails();
        $headers = $email->getHeaders();
        $this->assertSame('Hardware Lasers', $headers->get('X-Department')->getBodyAsString());
        $this->assertCount(1, iterator_to_array($headers->all('x-department'), false));
        $this->assertSame('Acme', $headers->get('X-Brand')->getBodyAsString());

        // The form shows what is inherited and from where.
        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->flushSession();
        $this->actingAs($admin)->get(route('admin.queues.edit', $lasers))->assertOk()
            ->assertSee(__('admin.queues.headers_inherited'))->assertSee('X-Brand: Acme')->assertSee(__('admin.queues.headers_from', ['queue' => 'General']));
        $this->actingAs($admin)->get(route('admin.queues.edit', $this->general))->assertDontSee(__('admin.queues.headers_inherited'));
    }

    public function test_html_reply_is_sanitized_and_has_text_alternative(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example',
            'format' => 'html',
            'body' => '<p>Hello <b>Carl</b><script>alert(1)</script></p>',
            'quote' => '0',
        ])->assertSessionHasNoErrors();

        [$email] = $this->sentEmails();
        $this->assertStringContainsString('<b>Carl</b>', $email->getHtmlBody());
        $this->assertStringNotContainsString('<script', $email->getHtmlBody());
        $this->assertStringContainsString('Hello Carl', $email->getTextBody());
    }

    public function test_reply_and_then_close(): void
    {
        $ticket = $this->ticket([], TicketState::Open);

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Fixed.',
            'status_id' => TicketStatus::forState(TicketState::Closed)->id,
        ]);

        $this->assertSame(TicketState::Closed, $ticket->fresh()->state());
    }

    public function test_reply_validates_addresses(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), [
            'to' => 'carl@customer.example, not-an-address', 'format' => 'text', 'body' => 'x',
        ])->assertSessionHasErrors('to');

        $this->assertSame(0, $ticket->articles()->count());
    }

    public function test_internal_note_is_never_sent(): void
    {
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.note', $ticket), ['format' => 'text', 'body' => 'Customer is VIP'])
            ->assertSessionHasNoErrors();

        $this->assertSame('note', $ticket->articles()->first()->type);
        $this->assertSame([], $this->sentEmails());
        $this->assertSame(TicketState::New, $ticket->fresh()->state());
    }

    public function test_forward_includes_original_and_its_attachments(): void
    {
        $ticket = $this->ticket(['subject' => 'Invoice question']);
        $original = $this->inbound($ticket);
        Storage::disk('local')->put('attachments/x/invoice', 'PDFDATA');
        $original->attachments()->create(['filename' => 'invoice.pdf', 'mime' => 'application/pdf', 'size' => 7, 'path' => 'attachments/x/invoice']);

        $this->actingAs($this->operator)->post(route('tickets.forward', $ticket), [
            'to' => 'accounting@partner.example', 'format' => 'text', 'body' => 'FYI', 'article_id' => $original->id,
        ])->assertSessionHasNoErrors();

        [$email] = $this->sentEmails();
        $this->assertSame("FW: Invoice question [#{$ticket->number}]", $email->getSubject());
        $this->assertStringContainsString('FYI', $email->getTextBody());
        $this->assertStringContainsString('My printer is on fire.', $email->getTextBody());
        $this->assertSame('invoice.pdf', $email->getAttachments()[0]->getFilename());
        $this->assertSame(TicketState::New, $ticket->fresh()->state()); // forwarding is not an answer
    }

    public function test_failed_sending_is_recorded_and_can_be_retried(): void
    {
        $ticket = $this->ticket();
        $this->app->instance(OutboundMailer::class, new class(app(OAuthTokens::class), app(\App\Portal\MagicLinks::class), app(\App\Support\Settings::class), app(\App\Support\MailHeaders::class), app(\App\Support\MailTemplates::class), app(\App\Support\Placeholders::class)) extends OutboundMailer
        {
            public function send(\App\Models\TicketArticle $article): void
            {
                throw new \RuntimeException('Connection refused');
            }
        });

        try {
            $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'x']);
        } catch (\RuntimeException) {
            // The sync queue rethrows after recording the failure.
        }

        $article = $ticket->articles()->where('type', 'outbound')->first();
        $this->assertSame('failed', $article->send_status);
        $this->assertSame('Connection refused', $article->send_error);

        $this->app->forgetInstance(OutboundMailer::class);
        $this->post(route('tickets.articles.resend', [$ticket, $article]))->assertSessionHas('status');
        $this->assertSame('sent', $article->fresh()->send_status);
    }

    public function test_account_smtp_transport_is_tls_only_and_supports_oauth(): void
    {
        $mailer = app(OutboundMailer::class);

        $starttls = MailAccount::create(['name' => 'A', 'email' => 'a@helpdesk.example', 'smtp_host' => 'smtp.example.com',
            'smtp_port' => 587, 'smtp_encryption' => 'starttls', 'credentials' => ['password' => 'secret']]);
        $transport = $mailer->transport($starttls);
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertFalse($transport->getStream()->isTLS());
        $this->assertSame('a@helpdesk.example', $transport->getUsername());

        $implicit = MailAccount::create(['name' => 'B', 'email' => 'b@helpdesk.example', 'smtp_host' => 'smtp.example.com',
            'smtp_port' => 465, 'smtp_encryption' => 'ssl', 'auth_type' => 'oauth', 'oauth_provider' => 'microsoft',
            'credentials' => ['access_token' => 'tok', 'expires_at' => now()->addHour()->timestamp]]);
        $transport = $mailer->transport($implicit);
        $this->assertTrue($transport->getStream()->isTLS());
        $this->assertSame('tok', $transport->getPassword());
    }

    public function test_queue_mail_account_is_used_as_sender(): void
    {
        $account = MailAccount::create(['name' => 'Helpdesk', 'email' => 'help@helpdesk.example', 'footer' => '-- {{app.name}} support']);
        $this->general->update(['send_mail_account_id' => $account->id]);
        $ticket = $this->ticket();

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Hi']);

        $article = $ticket->articles()->where('type', 'outbound')->first();
        $this->assertStringContainsString('-- Helpdesk support', $article->body_text);
        $this->assertStringEndsWith('@helpdesk.example', $article->message_id);
    }

    public function test_html_body_route_is_sandboxed_and_maps_inline_images(): void
    {
        $ticket = $this->ticket();
        $article = $this->inbound($ticket, ['is_html' => true, 'body_html' => '<p>Hi</p><img src="https://cid.invalid/logo%40x">']);
        Storage::disk('local')->put('attachments/x/logo', 'PNG');
        $image = $article->attachments()->create(['filename' => 'logo.png', 'mime' => 'image/png', 'size' => 3, 'path' => 'attachments/x/logo', 'content_id' => 'logo@x']);

        $response = $this->actingAs($this->operator)->get(route('tickets.articles.body', [$ticket, $article]))->assertOk();

        $response->assertSee(route('attachments.show', $image), false);
        $this->assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('script-src', $response->headers->get('Content-Security-Policy'));
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->get(route('attachments.show', $image))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_remote_images_load_only_after_show_images(): void
    {
        $ticket = $this->ticket();
        $article = $this->inbound($ticket, ['is_html' => true, 'body_html' => '<p>Hi</p><img src="https://tracker.example/pixel.gif">']);
        $cidOnly = $this->inbound($ticket, ['is_html' => true, 'body_html' => '<p>Logo</p><img src="https://cid.invalid/logo%40x">']);

        $this->assertTrue($article->hasRemoteImages());
        $this->assertFalse($cidOnly->hasRemoteImages());

        $page = $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertOk();
        $page->assertSee('data-show-images="frame-'.$article->id.'"', false);
        $page->assertDontSee('data-show-images="frame-'.$cidOnly->id.'"', false);
        $page->assertSee(route('tickets.articles.body', [$ticket, $article, 'images' => 1]), false);

        $blocked = $this->get(route('tickets.articles.body', [$ticket, $article]))->assertOk();
        $this->assertStringContainsString("img-src 'self' data:;", $blocked->headers->get('Content-Security-Policy'));
        $blocked->assertSee('<meta name="referrer" content="no-referrer">', false);

        $shown = $this->get(route('tickets.articles.body', [$ticket, $article, 'images' => 1]))->assertOk();
        $this->assertStringContainsString("img-src 'self' data: https: http:;", $shown->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('script-src', $shown->headers->get('Content-Security-Policy'));
    }

    public function test_attachments_require_access_to_the_ticket(): void
    {
        $ticket = $this->ticket(['queue_id' => $this->billing->id]);
        $article = $this->inbound($ticket);
        Storage::disk('local')->put('attachments/y/file', 'secret');
        $attachment = $article->attachments()->create(['filename' => 'evil.html', 'mime' => 'text/html', 'size' => 6, 'path' => 'attachments/y/file']);

        $this->actingAs($this->operator)->get(route('attachments.show', $attachment))->assertForbidden();

        $admin = User::factory()->admin()->create(['mfa_enabled' => false]);
        $this->actingAs($admin)->get(route('attachments.show', $attachment))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('Content-Disposition', 'attachment; filename=evil.html');
    }

    public function test_without_a_mail_account_only_notes_are_possible(): void
    {
        // Created by hand in a queue without a sending account: nothing to send from.
        $ticket = $this->ticket(['mail_account_id' => null, 'source' => 'manual']);
        $this->inbound($ticket);
        $message = __('tickets.no_mail_account', ['queue' => 'General']);

        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))
            ->assertOk()
            ->assertSee($message)
            ->assertDontSee('data-tab="reply"', false)
            ->assertDontSee('data-tab="forward"', false)
            ->assertDontSee(route('tickets.reply', $ticket), false)
            ->assertSee('data-tab="note"', false);

        $this->actingAs($this->operator)->post(route('tickets.reply', $ticket), ['to' => 'carl@customer.example', 'format' => 'text', 'body' => 'Hi'])
            ->assertSessionHasErrors(['mail' => $message]);
        $this->actingAs($this->operator)->post(route('tickets.forward', $ticket), ['to' => 'boss@customer.example', 'format' => 'text'])
            ->assertSessionHasErrors('mail');

        $this->assertSame(0, $ticket->articles()->where('type', 'outbound')->count());
        $this->assertCount(0, $this->sentEmails());
        $this->assertSame(TicketState::New, $ticket->fresh()->state());

        $this->actingAs($this->operator)->post(route('tickets.note', $ticket), ['format' => 'text', 'body' => 'Called back'])
            ->assertSessionHasNoErrors();

        // A sending account on the queue makes replies possible again.
        $account = MailAccount::create(['name' => 'Helpdesk', 'email' => 'help@helpdesk.example']);
        $this->general->update(['send_mail_account_id' => $account->id]);
        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertSee('data-tab="reply"', false)->assertDontSee($message);
    }

    public function test_a_queued_reply_whose_account_disappeared_fails_without_using_the_system_mailer(): void
    {
        $ticket = $this->ticket();
        $article = $ticket->articles()->create([
            'type' => 'outbound', 'to' => 'carl@customer.example', 'subject' => 'RE', 'body_text' => 'Hi',
            'message_id' => 'x@helpdesk.example', 'send_status' => 'queued',
        ]);
        $ticket->forceFill(['mail_account_id' => null])->save();

        \App\Jobs\SendArticleMail::dispatch($article->fresh());

        $this->assertSame('failed', $article->fresh()->send_status);
        $this->assertStringContainsString('no mail account', $article->fresh()->send_error);
        $this->assertCount(0, $this->sentEmails());

        // ...and it cannot be retried until an account exists.
        $this->actingAs($this->operator)->get(route('tickets.show', $ticket))->assertDontSee(route('tickets.articles.resend', [$ticket, $article]), false);
        $this->actingAs($this->operator)->post(route('tickets.articles.resend', [$ticket, $article]))->assertSessionHasErrors('mail');
    }
}
