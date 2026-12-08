<?php

namespace App\Jobs;

use App\Support\JobLog;
use App\Support\UrlGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/**
 * POSTs the standard JSON payload, or the rule's own content ($body), to a webhook.
 * The body is signed with HMAC-SHA256 in the X-Ticket-Signature header
 * ("sha256=<hex>") when a secret is set.
 */
class CallWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $url,
        public readonly ?string $secret,
        public readonly string $event,
        public readonly array $payload,
        public readonly ?string $body = null,
        public readonly string $contentType = 'application/json',
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(UrlGuard $guard): void
    {
        try {
            $target = $guard->resolve($this->url, config('ticket.webhooks.allow_private'));
        } catch (InvalidArgumentException $e) {
            JobLog::channel()->warning('Webhook refused.', ['event' => $this->event, 'url' => JobLog::host($this->url), 'reason' => JobLog::error($e)]);
            $this->fail($e);

            return;
        }

        $body = $this->body ?? json_encode($this->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        // Own JSON content can still break, e.g. a placeholder outside quotes whose value is text.
        if ($this->contentType === 'application/json' && ! self::isJson($body)) {
            $e = new InvalidArgumentException('The webhook content is not valid JSON after filling in the placeholders.');
            JobLog::channel()->warning('Webhook refused.', ['event' => $this->event, 'url' => JobLog::host($this->url), 'reason' => $e->getMessage()]);
            $this->fail($e);

            return;
        }
        $headers = ['X-Ticket-Event' => $this->event, 'User-Agent' => 'TicketSystem-Webhook/1.0'];

        if ($this->secret) {
            $headers['X-Ticket-Signature'] = 'sha256='.hash_hmac('sha256', $body, $this->secret);
        }

        $ip = str_contains($target['ip'], ':') ? "[{$target['ip']}]" : $target['ip'];

        $response = Http::withHeaders($headers)
            ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:{$ip}"]]])
            ->withoutRedirecting()
            ->timeout(config('ticket.webhooks.timeout'))
            ->withBody($body, $this->contentType)
            ->post($this->url)
            ->throw();

        JobLog::channel()->info('Webhook delivered.', ['event' => $this->event, 'url' => JobLog::host($this->url), 'status' => $response->status()]);
    }

    /** json_validate() needs PHP 8.3. */
    public static function isJson(string $text): bool
    {
        json_decode($text);

        return json_last_error() === JSON_ERROR_NONE;
    }
}
