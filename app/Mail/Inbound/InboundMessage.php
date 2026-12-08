<?php

namespace App\Mail\Inbound;

use Carbon\CarbonImmutable;

/**
 * A received email, independent of how it was fetched.
 * Addresses are lower-cased; message ids carry no angle brackets.
 */
final class InboundMessage
{
    /**
     * @param  list<array{email: string, name: string}>  $to
     * @param  list<array{email: string, name: string}>  $cc
     * @param  array<string, list<string>>  $headers  lower-cased header name => values
     * @param  list<string>  $references
     * @param  list<InboundAttachment>  $attachments
     */
    public function __construct(
        public readonly string $fromEmail,
        public readonly string $fromName,
        public readonly array $to,
        public readonly array $cc,
        public readonly string $subject,
        public readonly ?string $messageId,
        public readonly ?string $inReplyTo,
        public readonly array $references,
        public readonly array $headers,
        public readonly string $text,
        public readonly string $html,
        public readonly array $attachments,
        public readonly ?CarbonImmutable $date = null,
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /**
     * @return list<string>
     */
    public function headerValues(string $name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }

    /**
     * Every address the mail was delivered to, including envelope headers
     * added by the receiving server (covers Bcc'd aliases).
     *
     * @return list<string>
     */
    public function recipients(): array
    {
        $addresses = array_merge(array_column($this->to, 'email'), array_column($this->cc, 'email'));

        foreach (['delivered-to', 'x-original-to', 'envelope-to'] as $header) {
            foreach ($this->headerValues($header) as $value) {
                if (preg_match('/[^\s<>"]+@[^\s<>"]+/', $value, $match)) {
                    $addresses[] = strtolower($match[0]);
                }
            }
        }

        return array_values(array_unique(array_filter($addresses)));
    }

    /**
     * Message ids this mail refers to, most recent first.
     *
     * @return list<string>
     */
    public function threadIds(): array
    {
        return array_values(array_unique(array_filter([$this->inReplyTo, ...array_reverse($this->references)])));
    }

    public function isAutoSubmitted(): bool
    {
        $autoSubmitted = strtolower((string) $this->header('auto-submitted'));

        return ($autoSubmitted !== '' && $autoSubmitted !== 'no')
            || $this->header('x-autoreply') !== null
            || $this->header('x-autorespond') !== null
            || in_array(strtolower((string) $this->header('precedence')), ['auto_reply'], true);
    }
}
