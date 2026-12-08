<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\User;
use Symfony\Component\Mime\Email;

/**
 * Custom e-mail headers a queue adds to the mails it sends (replies, forwards,
 * resends, rule mails). Admins write them one per line as "Name: value";
 * values may contain {{placeholders}}. Headers that carry addresses, threading
 * or MIME structure are refused, so they can neither break mails nor spoof them.
 */
class MailHeaders
{
    public const MAX = 20;

    /** Lower-case names that are always set by the mailer itself. */
    public const RESERVED = [
        'from', 'to', 'cc', 'bcc', 'reply-to', 'sender', 'return-path', 'subject', 'date',
        'message-id', 'in-reply-to', 'references', 'mime-version', 'received',
        'dkim-signature', 'arc-seal', 'arc-message-signature', 'arc-authentication-results',
        'authentication-results', 'x-ticket-number',
    ];

    public function __construct(private readonly Placeholders $placeholders) {}

    /**
     * Parses the admin's text into name/value pairs and collects the problems.
     *
     * @return array{0: list<array{name: string, value: string}>, 1: list<string>}
     */
    public static function parse(?string $text): array
    {
        $headers = [];
        $errors = [];

        foreach (preg_split('/\R/', (string) $text) as $number => $raw) {
            $raw = trim($raw);
            $line = $number + 1;

            if ($raw === '') {
                continue;
            }

            if (! str_contains($raw, ':')) {
                $errors[] = __('admin.queues.headers_format', ['line' => $line]);

                continue;
            }

            [$name, $value] = array_map('trim', explode(':', $raw, 2));

            if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,75}$/', $name)) {
                $errors[] = __('admin.queues.headers_name', ['line' => $line]);
            } elseif (in_array(strtolower($name), self::RESERVED, true) || str_starts_with(strtolower($name), 'content-')) {
                $errors[] = __('admin.queues.headers_reserved', ['name' => $name]);
            } elseif ($value === '' || mb_strlen($value) > 500 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                $errors[] = __('admin.queues.headers_value', ['line' => $line]);
            } else {
                $headers[] = ['name' => $name, 'value' => $value];
            }
        }

        if (count($headers) > self::MAX) {
            $errors[] = __('admin.queues.headers_max', ['max' => self::MAX]);
        }

        return [$headers, $errors];
    }

    /**
     * Back to the "Name: value" text shown in the form.
     *
     * @param  list<array{name: string, value: string}>|null  $headers
     */
    public static function toText(?array $headers): string
    {
        return implode("\n", array_map(fn ($h) => $h['name'].': '.$h['value'], $headers ?? []));
    }

    /**
     * The headers of the ticket's queue (including those inherited from its
     * parent queues) with their placeholders filled in.
     *
     * @return array<string, string> name => value
     */
    public function for(Ticket $ticket, ?TicketArticle $article = null, ?User $agent = null): array
    {
        $values = [];

        foreach ($ticket->queue?->effectiveMailHeaders() ?? [] as $header) {
            // Placeholder values come from mails and customers: keep them on one line.
            $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $this->placeholders->render($header['value'], $ticket, $article, $agent));
            $values[$header['name']] = trim(mb_substr($value, 0, 900));
        }

        return array_filter($values, fn ($v) => $v !== '');
    }

    public function apply(Email $email, Ticket $ticket, ?TicketArticle $article = null, ?User $agent = null): void
    {
        $headers = $email->getHeaders();

        foreach ($this->for($ticket, $article, $agent) as $name => $value) {
            $headers->remove($name);
            $headers->addTextHeader($name, $value);
        }
    }
}
