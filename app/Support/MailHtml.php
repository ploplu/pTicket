<?php

namespace App\Support;

use Mews\Purifier\Facades\Purifier;

/**
 * HTML handling shared by inbound mail, agent replies and notes.
 */
class MailHtml
{
    /** Inline images are stored as this prefix + content id and mapped to attachment URLs on display. */
    public const CID_PREFIX = 'https://cid.invalid/';

    public static function sanitize(string $html): string
    {
        $html = preg_replace_callback(
            '/(["\'])cid:([^"\']+)\1/i',
            fn ($m) => $m[1].self::CID_PREFIX.rawurlencode($m[2]).$m[1],
            $html,
        );

        return trim(Purifier::clean($html, 'mail'));
    }

    public static function toText(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|tr|li|h[1-6]|blockquote)>/i'], "\n", $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    public static function fromText(string $text): string
    {
        return nl2br(e($text), false);
    }

    /**
     * Prefixes every line with "> " for a plain-text quote.
     */
    public static function quoteText(string $text): string
    {
        return implode("\n", array_map(fn ($line) => '> '.$line, explode("\n", rtrim($text))));
    }
}
