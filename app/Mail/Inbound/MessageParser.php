<?php

namespace App\Mail\Inbound;

use Carbon\CarbonImmutable;
use Throwable;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Turns a webklex message (fetched over IMAP or parsed from a raw .eml)
 * into an InboundMessage.
 */
class MessageParser
{
    public function fromRaw(string $raw): InboundMessage
    {
        return $this->fromWebklex(Message::fromString($raw, (new ClientManager)->getConfig()));
    }

    public function fromWebklex(Message $message): InboundMessage
    {
        $from = $message->get('from')->first();
        $rawHeader = (string) $message->getHeader()?->raw;
        $headers = $this->headers($rawHeader);
        $fromEmail = strtolower(trim((string) ($from->mail ?? '')));

        return new InboundMessage(
            fromEmail: $fromEmail,
            fromName: $this->senderName(trim((string) ($from->personal ?? '')), $headers['from'][0] ?? '', $fromEmail),
            to: $this->addresses($message, 'to'),
            cc: $this->addresses($message, 'cc'),
            subject: trim((string) $message->getSubject()),
            messageId: $this->messageId((string) $message->get('message_id')),
            inReplyTo: $this->messageId((string) $message->get('in_reply_to')),
            references: array_values(array_filter(array_map(
                fn ($id) => $this->messageId((string) $id),
                $message->get('references')->all(),
            ))),
            headers: $headers,
            text: $message->hasTextBody() ? $message->getTextBody() : '',
            html: $message->hasHTMLBody() ? $message->getHTMLBody() : '',
            attachments: $this->attachments($message),
            date: $this->date($message),
        );
    }

    /**
     * The sender's display name. iconv decodes the From header by the rules
     * (pieces of a split name are joined without a space, quoted encoded
     * words are decoded too), so its name wins when it belongs to the address.
     */
    private function senderName(string $personal, string $decodedFrom, string $email): string
    {
        if ($email !== '' && preg_match('/^\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^<]*?))\s*<([^>]+)>\s*$/s', $decodedFrom, $m)
            && strtolower(trim($m[3])) === $email) {
            $name = trim(stripslashes($m[1] !== '' ? $m[1] : $m[2]));
            if ($name !== '' && mb_check_encoding($name, 'UTF-8')) {
                return $name;
            }
        }

        // Last resort for names that are still encoded.
        if (str_contains($personal, '=?')) {
            $decoded = @iconv_mime_decode(trim($personal, '"'), ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($decoded) && $decoded !== '') {
                return trim($decoded);
            }
        }

        return $personal;
    }

    /**
     * @return list<array{email: string, name: string}>
     */
    private function addresses(Message $message, string $field): array
    {
        $result = [];

        foreach ($message->get($field)->all() as $address) {
            $email = strtolower(trim((string) ($address->mail ?? '')));

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $result[] = ['email' => $email, 'name' => trim((string) ($address->personal ?? ''))];
            }
        }

        return $result;
    }

    /**
     * @return array<string, list<string>>
     */
    private function headers(string $raw): array
    {
        $decoded = @iconv_mime_decode_headers($raw, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: [];
        $headers = [];

        foreach ($decoded as $name => $value) {
            $headers[strtolower($name)] = array_map('strval', (array) $value);
        }

        return $headers;
    }

    /**
     * @return list<InboundAttachment>
     */
    private function attachments(Message $message): array
    {
        $result = [];

        foreach ($message->getAttachments() as $attachment) {
            $name = (string) ($attachment->name ?: $attachment->filename ?: 'attachment');
            // webklex falls back to a content hash when the part has no Content-ID.
            $contentId = $attachment->id === $attachment->hash ? '' : trim((string) $attachment->id, '<> ');

            $result[] = new InboundAttachment(
                filename: $name,
                mime: (string) ($attachment->content_type ?: 'application/octet-stream'),
                content: (string) $attachment->content,
                contentId: $contentId !== '' ? $contentId : null,
                inline: strtolower((string) $attachment->disposition) === 'inline',
            );
        }

        return $result;
    }

    private function messageId(string $value): ?string
    {
        $value = trim($value, " \t\r\n<>");

        return $value !== '' ? substr($value, 0, 250) : null;
    }

    private function date(Message $message): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::instance($message->get('date')->toDate());
        } catch (Throwable) {
            return null;
        }
    }
}
