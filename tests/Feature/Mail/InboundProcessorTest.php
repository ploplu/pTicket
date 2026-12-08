<?php

namespace Tests\Feature\Mail;

use App\Enums\TicketState;
use App\Enums\UserClassification;
use App\Enums\UserType;
use App\Mail\Inbound\InboundProcessor;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class InboundProcessorTest extends InboundTestCase
{
    public function test_new_mail_creates_customer_ticket_and_article(): void
    {
        $this->assertSame(InboundProcessor::CREATED, $this->receive('new-ticket.eml'));

        $customer = User::where('email', 'alice@customer.example')->firstOrFail();
        $this->assertSame('Alice Müller', $customer->name);
        $this->assertSame(UserType::Customer, $customer->type);
        $this->assertSame(UserClassification::Human, $customer->classification);
        $this->assertNull($customer->password);

        $ticket = Ticket::firstOrFail();
        $this->assertMatchesRegularExpression('/^\d{8}-0001$/', $ticket->number);
        $this->assertSame('Printer broken', $ticket->subject);
        $this->assertSame($this->general->id, $ticket->queue_id);
        $this->assertSame(TicketState::New, $ticket->state());
        $this->assertSame($customer->id, $ticket->customer_id);
        $this->assertSame('email', $ticket->source);

        $article = $ticket->articles->first();
        $this->assertSame('inbound', $article->type);
        $this->assertSame('new-1@customer.example', $article->message_id);
        $this->assertSame('"Alice Müller" <alice@customer.example>', $article->from);
        $this->assertSame('boss@customer.example', $article->cc);
        $this->assertSame('Hello, the printer is broken.', trim($article->body_text));
    }

    public function test_encoded_sender_names_are_decoded_and_stored_ones_repaired(): void
    {
        $from = 'From: "Alice =?UTF-8?Q?M=C3=BCller?=" <Alice@Customer.example>';

        // Quoted encoded word split in two pieces: joined without a space.
        $this->receive('new-ticket.eml', [
            $from => 'From: "=?utf-8?B?TEdTIC0gTMOrdHplYnVl?= =?utf-8?B?cmdlciBHdWlkZW4gYSBTY291dGVu?=" <no-reply@mail.lgs.lu>',
            '<new-1@customer.example>' => '<lgs-1@mail.lgs.lu>',
        ]);
        $this->assertSame('LGS - Lëtzebuerger Guiden a Scouten', User::where('email', 'no-reply@mail.lgs.lu')->value('name'));
        $this->assertSame('"LGS - Lëtzebuerger Guiden a Scouten" <no-reply@mail.lgs.lu>', Ticket::first()->articles->first()->from);

        // A customer saved with a still-encoded name gets the decoded one.
        $alice = User::factory()->create(['email' => 'alice@customer.example', 'name' => '=?UTF-8?Q?Alice_M=C3=BCller?=']);
        $this->receive('new-ticket.eml');
        $this->assertSame('Alice Müller', $alice->fresh()->name);
    }

    public function test_html_is_sanitized_and_inline_images_are_kept(): void
    {
        $this->receive('new-ticket.eml');
        $html = Ticket::first()->articles->first()->body_html;

        $this->assertStringContainsString('<b>printer</b>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('https://cid.invalid/logo123', $html);
    }

    public function test_attachments_are_stored_with_safe_names(): void
    {
        $this->receive('new-ticket.eml');
        $attachments = Ticket::first()->articles->first()->attachments->keyBy('filename');

        $this->assertEqualsCanonicalizing(['evil log.txt', 'logo.png'], $attachments->keys()->all());
        $this->assertSame('logo123', $attachments['logo.png']->content_id);
        $this->assertNull($attachments['evil log.txt']->content_id);
        $this->assertSame('error log', Storage::disk('local')->get($attachments['evil log.txt']->path));
        $this->assertStringStartsWith('attachments/', $attachments['evil log.txt']->path);
    }

    public function test_duplicate_message_ids_are_skipped(): void
    {
        $this->receive('new-ticket.eml');

        $this->assertSame(InboundProcessor::DUPLICATE, $this->receive('new-ticket.eml'));
        $this->assertSame(1, Ticket::count());
    }

    public function test_reply_with_subject_tag_is_appended(): void
    {
        $this->receive('new-ticket.eml');
        $ticket = Ticket::first();

        $this->assertSame(InboundProcessor::APPENDED, $this->receive('reply-tag.eml', ['{NUMBER}' => $ticket->number]));
        $this->assertSame(1, Ticket::count());
        $this->assertSame(2, $ticket->articles()->count());
    }

    public function test_reply_with_in_reply_to_header_is_appended(): void
    {
        $this->receive('new-ticket.eml');

        $this->assertSame(InboundProcessor::APPENDED, $this->receive('reply-header.eml'));
        $this->assertSame(1, Ticket::count());
    }

    public function test_reply_reopens_a_closed_ticket_and_records_history(): void
    {
        $this->receive('new-ticket.eml');
        $ticket = Ticket::first();
        $ticket->transitionTo(TicketStatus::forState(TicketState::Open));
        $ticket->transitionTo(TicketStatus::forState(TicketState::Closed));

        $this->receive('reply-header.eml');

        $ticket->refresh();
        $this->assertSame(TicketState::Open, $ticket->state());
        $this->assertNull($ticket->closed_at);
        $this->assertSame(
            ['New → Open', 'Open → Closed', 'Closed → Open'],
            $ticket->history->map(fn ($h) => "{$h->old_value} → {$h->new_value}")->all(),
        );
    }

    public function test_reply_to_a_deleted_ticket_starts_a_new_one(): void
    {
        $this->receive('new-ticket.eml');
        Ticket::first()->transitionTo(TicketStatus::forState(TicketState::Deleted));

        $this->assertSame(InboundProcessor::CREATED, $this->receive('reply-header.eml'));
        $this->assertSame(2, Ticket::count());
    }

    public function test_tickets_trashed_on_arrival_have_no_history(): void
    {
        $this->assertSame(InboundProcessor::TRASHED, $this->receive('spam.eml'));

        $ticket = Ticket::firstOrFail();
        $this->assertSame(TicketState::Deleted, $ticket->state());
        $this->assertNull($ticket->queue_id);
        $this->assertFalse($ticket->audit_enabled);
        $this->assertSame(0, $ticket->history()->count());
        $this->assertSame(UserClassification::Spam, User::where('email', 'winner@lottery.example')->first()->classification);
    }

    public function test_mail_from_own_addresses_is_ignored(): void
    {
        $raw = str_replace('Alice@Customer.example', 'support@helpdesk.example', file_get_contents(base_path('tests/Fixtures/mail/new-ticket.eml')));
        $message = app(\App\Mail\Inbound\MessageParser::class)->fromRaw($raw);

        $this->assertSame(InboundProcessor::IGNORED, app(InboundProcessor::class)->process($this->account, $message));
        $this->assertSame(0, Ticket::count());
    }

    public function test_ticket_numbers_increase_per_day(): void
    {
        $this->receive('new-ticket.eml');
        $this->receive('sales.eml');

        $numbers = Ticket::orderBy('id')->pluck('number')->all();
        $this->assertStringEndsWith('-0001', $numbers[0]);
        $this->assertStringEndsWith('-0002', $numbers[1]);
    }
}
