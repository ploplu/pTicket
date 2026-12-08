<?php

namespace App\Notifications;

use App\Support\Branding;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MfaCodeNotification extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('account.mfa_mail_subject', ['app' => app(Branding::class)->name()]))
            ->line(__('account.mfa_mail_intro'))
            ->line('**'.$this->code.'**')
            ->line(__('account.mfa_mail_expiry', ['minutes' => $this->minutes]))
            ->line(__('account.mfa_mail_ignore'));
    }
}
