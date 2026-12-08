<?php

namespace App\Notifications;

use App\Mail\RuleMail;
use App\Models\Ticket;
use App\Support\Branding;
use App\Support\MailHeaders;
use App\Support\Placeholders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells queue members that a new ticket arrived (queue setting "alert_on_new"),
 * with the queue's notification template or else the built-in text.
 */
class NewTicketAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Ticket $ticket) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage|RuleMail
    {
        $ticket = $this->ticket->loadMissing(['queue.alertTemplate', 'customer', 'status', 'owner']);

        if ($template = $ticket->queue?->alertTemplate) {
            $placeholders = app(Placeholders::class);
            $article = $ticket->articles()->oldest('id')->first();

            // Plain text like rule mails, also marked Auto-Submitted and carrying the queue's headers.
            return (new RuleMail(
                $placeholders->render($template->subject, $ticket, $article),
                $placeholders->render($template->body, $ticket, $article),
                app(MailHeaders::class)->for($ticket, $article),
            ))->to($notifiable->routeNotificationFor('mail', $this));
        }

        $queue = (string) $ticket->queue?->name;

        return (new MailMessage)
            ->subject(__('tickets.alert_subject', [
                'app' => app(Branding::class)->name(),
                'number' => $ticket->number,
                'queue' => $queue,
                'subject' => $ticket->subject,
            ]))
            ->line(__('tickets.alert_intro', ['queue' => $queue]))
            ->line(__('tickets.alert_from', ['from' => (string) $ticket->customer?->email]))
            ->line(__('tickets.alert_subject_line', ['subject' => $ticket->subject]))
            ->action($ticket->number, route('tickets.show', $ticket))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated'));
    }
}
