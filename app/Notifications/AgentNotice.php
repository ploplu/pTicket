<?php

namespace App\Notifications;

use App\Models\Ticket;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something happened on a ticket an agent cares about. Always shown in the
 * app (🔔); also mailed when the agent chose so for this kind.
 *
 * kind: assigned | reply | note | mention | pending
 */
class AgentNotice extends Notification
{
    public const KINDS = ['assigned', 'reply', 'note', 'mention', 'pending'];

    /** Kinds mailed unless the agent switched them off. */
    public const MAIL_BY_DEFAULT = ['assigned', 'mention', 'pending'];

    public function __construct(
        public readonly string $kind,
        public readonly Ticket $ticket,
        public readonly ?string $actor = null,
        public readonly ?string $excerpt = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable->wantsNotificationMail($this->kind) ? ['database', 'mail'] : ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'ticket_id' => $this->ticket->id,
            'number' => $this->ticket->number,
            'subject' => $this->ticket->subject,
            'actor' => $this->actor,
            'excerpt' => $this->excerpt !== null ? mb_substr(trim($this->excerpt), 0, 200) : null,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $text = __('notifications.kinds.'.$this->kind, ['actor' => $this->actor ?? '–', 'number' => $this->ticket->number]);

        return (new MailMessage)
            ->subject('['.$this->ticket->number.'] '.$text)
            ->line($text)
            ->line($this->ticket->subject)
            ->when($this->excerpt, fn (MailMessage $m) => $m->line('“'.mb_substr(trim((string) $this->excerpt), 0, 500).'”'))
            ->action(__('notifications.open'), route('tickets.show', $this->ticket))
            ->line(__('notifications.mail_footer'))
            ->withSymfonyMessage(fn ($message) => $message->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated'));
    }
}
