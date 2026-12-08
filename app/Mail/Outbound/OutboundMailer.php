<?php

namespace App\Mail\Outbound;

use App\Mail\OAuth\OAuthTokens;
use App\Models\MailAccount;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Portal\MagicLinks;
use App\Support\MailHeaders;
use App\Support\MailHtml;
use App\Support\MailTemplates;
use App\Support\Placeholders;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Transport\Smtp\Auth\XOAuth2Authenticator;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Sends outbound ticket articles through the SMTP server of the mail account
 * that belongs to the ticket's queue (or the account the ticket arrived on).
 * Without such an account nothing is sent (NoMailAccountException). An account
 * without its own SMTP server sends through the application's default mailer.
 */
class OutboundMailer
{
    public function __construct(
        private readonly OAuthTokens $tokens,
        private readonly MagicLinks $magicLinks,
        private readonly Settings $settings,
        private readonly MailHeaders $mailHeaders,
        private readonly MailTemplates $mailTemplates,
        private readonly Placeholders $placeholders,
    ) {}

    public function send(TicketArticle $article): void
    {
        $ticket = $article->ticket;
        $account = $this->accountFor($ticket) ?? throw new NoMailAccountException(__('tickets.no_mail_account', ['queue' => $ticket->queue?->name ?? '–']));

        $this->transport($account)->send($this->build($article, $account));
    }

    /**
     * The account a ticket is answered from: the queue's sending account, else
     * the account the ticket arrived on. It provides the From address and the
     * footer; its SMTP server is used when one is configured.
     */
    public function accountFor(Ticket $ticket): ?MailAccount
    {
        $ticket->loadMissing(['queue.sendMailAccount', 'mailAccount']);

        return $ticket->queue?->sendMailAccount ?? $ticket->mailAccount;
    }

    public function fromAddress(?MailAccount $account, ?Ticket $ticket = null): Address
    {
        if ($account) {
            return new Address($account->email, $account->name);
        }

        return new Address((string) config('mail.from.address'), (string) config('mail.from.name'));
    }

    public function build(TicketArticle $article, ?MailAccount $account): Email
    {
        $text = (string) $article->body_text;
        $html = $article->is_html ? $article->body_html : null;

        // The portal link is added at send time only, so no usable token is ever stored.
        // Its wording follows the customer's language, like the portal does.
        // A chosen notification template replaces that wording (its text only, not its subject).
        if (($url = $this->portalLink($article)) && ($template = $this->mailTemplates->get('portal_link_template'))) {
            $block = trim($this->placeholders->render($template->body, $article->ticket, extra: ['portal.link' => $url]));
            $text .= "\n\n".$block;
            $html = $html !== null ? $html.'<p style="font-size:12px;color:#666">'.str_replace(e($url), '<a href="'.e($url).'">'.e($url).'</a>', MailHtml::fromText($block)).'</p>' : null;
        } elseif ($url) {
            $locale = $article->ticket->customer?->preferredLocale();
            $text .= "\n\n".__('portal.mail_link_text', ['url' => $url], $locale);
            $html = $html !== null ? $html.'<p style="font-size:12px;color:#666"><a href="'.e($url).'">'.e(__('portal.mail_link_html', [], $locale)).'</a></p>' : null;
        }

        $email = (new Email)
            ->from($this->fromAddress($account, $article->ticket))
            ->subject((string) $article->subject)
            ->text($text);

        foreach (['to' => 'addTo', 'cc' => 'addCc', 'bcc' => 'addBcc'] as $field => $method) {
            foreach (TicketArticle::splitAddresses($article->{$field}) as $address) {
                $email->{$method}($address);
            }
        }

        if ($html) {
            $email->html($this->wrapHtml($html));
        }

        $headers = $email->getHeaders();
        $headers->addIdHeader('Message-ID', $article->message_id);
        $headers->addTextHeader('X-Ticket-Number', $article->ticket->number);

        // RFC 3834: tells the customer's mail system not to answer our automatic answer.
        if ($article->auto_reply) {
            $headers->addTextHeader('Auto-Submitted', 'auto-replied');
        }

        if ($article->in_reply_to) {
            $headers->addIdHeader('In-Reply-To', $article->in_reply_to);
        }

        $references = array_values(array_diff($article->ticket->messageIds(), [$article->message_id]));

        if ($references) {
            $headers->addIdHeader('References', array_slice($references, -20));
        }

        $author = $article->author;
        $this->mailHeaders->apply($email, $article->ticket, $article, $author?->isStaff() ? $author : null);

        foreach ($article->attachments as $attachment) {
            $email->attachFromPath(Storage::disk('local')->path($attachment->path), $attachment->filename, $attachment->mime ?: null);
        }

        return $email;
    }

    public function transport(?MailAccount $account): TransportInterface
    {
        if (! $account?->smtp_host) {
            return app('mailer')->getSymfonyTransport();
        }

        // "ssl"/"tls" = implicit TLS; "starttls" = upgrade, and refuse to continue without it.
        $implicitTls = in_array($account->smtp_encryption, ['ssl', 'tls'], true);
        $transport = new EsmtpTransport($account->smtp_host, (int) $account->smtp_port, $implicitTls);

        if (! $implicitTls) {
            $transport->setRequireTls(true);
        }

        $transport->setUsername($account->smtp_username ?: ($account->imap_username ?: $account->email));

        if ($account->usesOAuth()) {
            $transport->setAuthenticators([new XOAuth2Authenticator]);
            $transport->setPassword($this->tokens->accessToken($account));
        } else {
            $transport->setPassword((string) $account->credential('password'));
        }

        return $transport;
    }

    /**
     * Connects to the account's SMTP server and signs in (EHLO, STARTTLS, AUTH),
     * without sending. With a recipient it also sends a short test mail from the
     * account's address, which shows whether the server lets this sign-in send
     * as that address (e.g. "Send As" for a Microsoft 365 shared mailbox).
     *
     * @throws \Throwable when connecting, signing in or sending fails
     */
    public function testSmtp(MailAccount $account, ?string $to = null): void
    {
        if (! $account->smtp_host) {
            throw new \RuntimeException(__('admin.mail.smtp_test_no_server'));
        }

        $transport = $this->transport($account);

        if ($to === null) {
            /** @var EsmtpTransport $transport */
            $transport->start(); // EHLO, STARTTLS and AUTH happen here
            $transport->stop();

            return;
        }

        $transport->send((new Email)
            ->from($this->fromAddress($account))
            ->to($to)
            ->subject(__('admin.mail.smtp_test_subject', ['name' => $account->name]))
            ->text(__('admin.mail.smtp_test_body', ['name' => $account->name, 'email' => $account->email, 'host' => $account->smtp_host, 'app' => config('app.name')])));
    }

    /**
     * A magic link for the ticket's customer, when the customer is a direct
     * recipient (To/Cc) and portal links are enabled. Bcc never gets one.
     */
    private function portalLink(TicketArticle $article): ?string
    {
        $ticket = $article->ticket;
        $customer = $ticket->customer;

        if (! $this->settings->get('portal_links', true) || ! $customer || $customer->isStaff()) {
            return null;
        }

        $recipients = array_merge(TicketArticle::splitAddresses($article->to), TicketArticle::splitAddresses($article->cc));

        return in_array(strtolower($customer->email), $recipients, true) ? $this->magicLinks->create($ticket, $customer) : null;
    }

    private function wrapHtml(string $body): string
    {
        return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$body.'</body></html>';
    }
}
