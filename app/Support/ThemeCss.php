<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Validates and normalises the "custom CSS" of an admin-made theme.
 *
 * Allowed: plain rules (`selector { property: value; }`), nested inside at most
 * one level of @media or @supports. Refused outright: every other at-rule
 * (@import, @font-face, @charset, ...), url(), image-set(), expression(),
 * behaviours/bindings, backslash escapes (used to hide the above), and
 * angle brackets. The result is rebuilt from the parsed tokens, so nothing
 * unparsed is ever served.
 */
class ThemeCss
{
    public const MAX_LENGTH = 20000;

    private const FORBIDDEN = [
        '/url\s*\(/i' => 'url() is not allowed: themes cannot load files.',
        '/image-set\s*\(/i' => 'image-set() is not allowed.',
        '/expression\s*\(/i' => 'expression() is not allowed.',
        '/javascript\s*:/i' => '"javascript:" is not allowed.',
        '/(-moz-binding|behavior\s*:)/i' => 'Bindings and behaviours are not allowed.',
        '/\\\\/' => 'Backslash escapes are not allowed.',
        '/[<>]/' => 'Angle brackets are not allowed (use descendant selectors instead of ">").',
    ];

    private string $css;

    private int $pos = 0;

    /**
     * @throws InvalidArgumentException with a message for the admin
     */
    public function sanitize(string $css): string
    {
        if (mb_strlen($css) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('The custom CSS is too long (max '.self::MAX_LENGTH.' characters).');
        }

        $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? '';

        if (str_contains($css, '/*')) {
            throw new InvalidArgumentException('Unclosed comment.');
        }

        foreach (self::FORBIDDEN as $pattern => $message) {
            if (preg_match($pattern, $css)) {
                throw new InvalidArgumentException($message);
            }
        }

        $this->css = $css;
        $this->pos = 0;

        return trim($this->block(0));
    }

    private function block(int $depth): string
    {
        $out = '';

        while (true) {
            $this->skipSpace();

            if ($this->pos >= strlen($this->css)) {
                if ($depth > 0) {
                    throw new InvalidArgumentException('Missing "}" at the end.');
                }

                return $out;
            }

            if ($this->css[$this->pos] === '}') {
                if ($depth === 0) {
                    throw new InvalidArgumentException('Unexpected "}".');
                }
                $this->pos++;

                return $out;
            }

            $prelude = $this->readUntil('{');
            $indent = str_repeat('  ', $depth);

            if (str_starts_with($prelude, '@')) {
                if (! preg_match('/^@(media|supports)\s+[^;{}]+$/i', $prelude)) {
                    throw new InvalidArgumentException('Only @media and @supports blocks are allowed, not "'.strtok($prelude, " \t\n").'".');
                }
                if ($depth > 0) {
                    throw new InvalidArgumentException('@media and @supports cannot be nested.');
                }
                $out .= $indent.$prelude." {\n".$this->block($depth + 1).$indent."}\n";

                continue;
            }

            if (! preg_match('/^[a-zA-Z0-9\s.#:,*()\[\]="\'_+~^$|-]+$/', $prelude)) {
                throw new InvalidArgumentException('Invalid selector "'.mb_substr($prelude, 0, 60).'".');
            }

            $out .= $indent.$prelude." {\n".$this->declarations($depth + 1).$indent."}\n";
        }
    }

    private function declarations(int $depth): string
    {
        $body = $this->readUntil('}');
        $out = '';

        foreach (array_filter(array_map('trim', explode(';', $body))) as $declaration) {
            if (! preg_match('/^(-{0,2}[a-zA-Z][a-zA-Z0-9-]*)\s*:\s*(.+)$/s', $declaration, $m)) {
                throw new InvalidArgumentException('Invalid declaration "'.mb_substr($declaration, 0, 60).'".');
            }

            $value = preg_replace('/\s+/', ' ', trim($m[2]));

            if (! preg_match('/^[a-zA-Z0-9\s#%.,()\/"\'+*_!-]+$/', $value)) {
                throw new InvalidArgumentException('Invalid value for "'.$m[1].'".');
            }

            $out .= str_repeat('  ', $depth).strtolower($m[1]).': '.$value.";\n";
        }

        return $out;
    }

    /**
     * Reads up to (and consumes) the delimiter; braces inside are an error.
     */
    private function readUntil(string $delimiter): string
    {
        $end = strpos($this->css, $delimiter, $this->pos);

        if ($end === false) {
            throw new InvalidArgumentException('Missing "'.$delimiter.'".');
        }

        $chunk = substr($this->css, $this->pos, $end - $this->pos);

        if (strpbrk($chunk, '{}') !== false) {
            throw new InvalidArgumentException('Unbalanced braces near "'.mb_substr(trim($chunk), 0, 40).'".');
        }

        $this->pos = $end + 1;

        return trim(preg_replace('/\s+/', ' ', $chunk));
    }

    private function skipSpace(): void
    {
        while ($this->pos < strlen($this->css) && ctype_space($this->css[$this->pos])) {
            $this->pos++;
        }
    }
}
