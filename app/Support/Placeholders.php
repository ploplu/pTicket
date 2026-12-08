<?php

namespace App\Support;

use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\User;

/**
 * Replaces {{placeholders}} in signatures, footers, notification templates
 * and rule mails. Known placeholders without a value here (the agent in a
 * rule mail) become empty; unknown ones are left untouched.
 */
class Placeholders
{
    /** Every placeholder, in the order the editors list them. */
    public const NAMES = [
        'ticket.number', 'ticket.subject', 'ticket.status', 'ticket.priority', 'ticket.priority_name',
        'ticket.type', 'ticket.source', 'ticket.created', 'ticket.tags', 'ticket.url',
        'queue.name', 'customer.name', 'customer.email', 'owner.name', 'owner.email',
        'article.from', 'article.subject', 'article.text',
        'agent.name', 'agent.email', 'agent.team', 'agent.phone',
        'request.name', 'request.email', 'request.topic', 'request.text', 'request.link', 'request.hours',
        'portal.link', 'login.link', 'login.minutes',
        'app.name', 'date', 'time',
    ];

    private const PATTERN = '/\{\{\s*([a-z]+\.[a-z_]+|[a-z]+)\s*\}\}/i';

    public function __construct(private readonly Branding $branding) {}

    /**
     * @return array<string, string>
     */
    public function values(?Ticket $ticket = null, ?TicketArticle $article = null, ?User $agent = null): array
    {
        $values = [
            'app.name' => $this->branding->name(),
            'date' => LocalTime::format(now(), 'Y-m-d'),
            'time' => LocalTime::format(now(), 'H:i'),
        ];

        if ($ticket) {
            $values += [
                'ticket.number' => $ticket->number,
                'ticket.subject' => $ticket->subject,
                'ticket.priority' => (string) $ticket->priority,
                'ticket.priority_name' => (string) __('tickets.priorities.'.$ticket->priority),
                'ticket.status' => (string) $ticket->status?->name,
                'ticket.type' => (string) $ticket->type?->name,
                'ticket.source' => (string) __('tickets.sources.'.$ticket->source),
                'ticket.created' => LocalTime::format($ticket->created_at),
                'ticket.tags' => $ticket->exists ? $ticket->tags()->pluck('name')->join(', ') : '',
                'ticket.url' => $ticket->exists ? route('tickets.show', $ticket) : '',
                'queue.name' => (string) $ticket->queue?->name,
                'customer.name' => (string) $ticket->customer?->name,
                'customer.email' => (string) $ticket->customer?->email,
                'owner.name' => (string) $ticket->owner?->name,
                'owner.email' => (string) $ticket->owner?->email,
            ];
        }

        if ($article) {
            $values += [
                'article.from' => (string) $article->from,
                'article.subject' => (string) $article->subject,
                'article.text' => (string) $article->body_text,
            ];
        }

        if ($agent) {
            $values += [
                'agent.name' => $agent->name,
                'agent.email' => $agent->email,
                'agent.team' => (string) $agent->team,
                'agent.phone' => (string) $agent->phone,
            ];
        }

        return $values;
    }

    /**
     * @param  array<string, string>  $extra  more values, e.g. the request.* ones of a web form confirmation
     */
    public function render(string $template, ?Ticket $ticket = null, ?TicketArticle $article = null, ?User $agent = null, array $extra = []): string
    {
        $values = $extra + $this->values($ticket, $article, $agent);

        return preg_replace_callback(
            self::PATTERN,
            fn ($m) => $values[strtolower($m[1])] ?? (in_array(strtolower($m[1]), self::NAMES, true) ? '' : $m[0]),
            $template,
        );
    }

    /**
     * Like render(), for a JSON template: values are JSON-escaped without the quotes,
     * so "{{ticket.subject}}" stays a valid JSON string whatever the subject contains.
     *
     * @param  array<string, string>  $extra
     */
    public function renderJson(string $json, ?Ticket $ticket = null, ?TicketArticle $article = null, array $extra = []): string
    {
        $values = array_map(
            fn ($v) => substr(json_encode((string) $v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1),
            $extra + $this->values($ticket, $article),
        );

        return preg_replace_callback(
            self::PATTERN,
            fn ($m) => $values[strtolower($m[1])] ?? (in_array(strtolower($m[1]), self::NAMES, true) ? '' : $m[0]),
            $json,
        );
    }

    /**
     * Like render(), for sanitised HTML: values are HTML-escaped and the
     * result is sanitised again (a value cannot add markup or unsafe links).
     *
     * @param  array<string, string>  $extra
     */
    public function renderHtml(string $html, ?Ticket $ticket = null, ?TicketArticle $article = null, ?User $agent = null, array $extra = []): string
    {
        $values = array_map(fn ($v) => e((string) $v), $extra + $this->values($ticket, $article, $agent));

        $rendered = preg_replace_callback(
            self::PATTERN,
            fn ($m) => $values[strtolower($m[1])] ?? (in_array(strtolower($m[1]), self::NAMES, true) ? '' : $m[0]),
            self::decodeInUrls($html),
        );

        return MailHtml::sanitize($rendered);
    }

    /**
     * Turns URL-encoded placeholders (%7B%7Bticket.url%7D%7D, as the HTML
     * sanitiser writes them inside href/src) back into {{ticket.url}}.
     */
    public static function decodeInUrls(string $html): string
    {
        return preg_replace('/%7B%7B\s*([a-z]+\.[a-z_]+|[a-z]+)\s*%7D%7D/i', '{{$1}}', $html);
    }

    /**
     * Whether a text contains the given placeholder.
     */
    public static function uses(string $text, string $name): bool
    {
        preg_match_all(self::PATTERN, $text, $matches);

        return in_array($name, array_map('strtolower', $matches[1]), true);
    }

    /**
     * The placeholders in a text that do not exist (typos), as written.
     *
     * @return list<string>
     */
    public static function unknown(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $matches);

        return array_values(array_unique(array_filter(
            $matches[1],
            fn ($name) => ! in_array(strtolower($name), self::NAMES, true),
        )));
    }
}
