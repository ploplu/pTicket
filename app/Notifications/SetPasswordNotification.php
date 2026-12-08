<?php

namespace App\Notifications;

use App\Mail\RuleMail;
use App\Support\Branding;
use App\Support\MailTemplates;
use App\Support\Placeholders;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lets a customer choose a password for the portal. Sent to the customer's
 * own address, so only the mailbox owner can create the login. Uses the
 * notification template chosen in the settings, or else the built-in text.
 */
class SetPasswordNotification extends Notification
{
    public function __construct(public readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage|RuleMail
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $minutes = config('auth.passwords.users.expire');

        if ($template = app(MailTemplates::class)->get('portal_login_template')) {
            $values = [
                'login.link' => $url,
                'login.minutes' => (string) $minutes,
                'customer.name' => (string) $notifiable->name,
                'customer.email' => (string) $notifiable->email,
            ];
            $placeholders = app(Placeholders::class);

            return (new RuleMail(
                $placeholders->render($template->subject, extra: $values),
                $placeholders->render($template->body, extra: $values),
            ))->to($notifiable->email);
        }

        return (new MailMessage)
            ->subject(__('portal.set_password_subject', ['app' => app(Branding::class)->name()]))
            ->line(__('portal.set_password_intro'))
            ->action(__('portal.set_password_action'), $url)
            ->line(__('portal.set_password_expiry', ['minutes' => $minutes]))
            ->line(__('portal.set_password_ignore'));
    }
}
