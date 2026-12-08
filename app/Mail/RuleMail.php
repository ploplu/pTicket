<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Plain-text mail sent by an event rule's "send_mail" action.
 */
class RuleMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $mailSubject,
        public readonly string $body,
        /** The queue's custom headers, already filled in (name => value). */
        public readonly array $extraHeaders = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.rule-text', with: ['body' => $this->body]);
    }

    public function headers(): Headers
    {
        // Mark as automatic so other systems (and our own pre-filter) do not auto-reply.
        return new Headers(text: ['Auto-Submitted' => 'auto-generated'] + $this->extraHeaders);
    }
}
