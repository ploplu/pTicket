<?php

namespace App\Mail;

use App\Models\WebRequest;
use App\Tickets\WebForm;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Asks the sender of a public-form request to confirm their address. Sent
 * right away (not queued) so a broken mail setup shows up on the form.
 */
class WebRequestConfirmation extends Mailable
{
    /**
     * @param  string  $topic  the chosen topic, in the visitor's language
     */
    public function __construct(
        public readonly WebRequest $request,
        public readonly string $topic,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('landing.confirm_mail.subject', ['subject' => $this->topic]));
    }

    public function content(): Content
    {
        return new Content(text: 'mail.web-request-confirm', with: [
            'name' => $this->request->name,
            'subject' => $this->topic,
            'url' => $this->url,
            'hours' => WebForm::CONFIRM_HOURS,
        ]);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['Auto-Submitted' => 'auto-generated']);
    }
}
