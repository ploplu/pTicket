<?php

namespace App\Support\Captcha;

use App\Support\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * Invisible captcha without third parties (the ALTCHA scheme): the server picks
 * a secret number up to a maximum and sends SHA-256(salt + number) with an HMAC
 * signature; the browser tries numbers until the hash matches and sends the
 * number back. People see nothing; a bot has to spend the same computing time
 * on every single form it sends. Each solution works once and expires.
 */
class ProofOfWork
{
    /** Forms that can ask for it (setting "captcha_forms"). */
    public const FORMS = ['request', 'login', 'password'];

    /** Strength => the highest secret number (the browser tries half of them on average). */
    public const LEVELS = ['low' => 100_000, 'medium' => 500_000, 'high' => 2_000_000];

    public const DEFAULT_LEVEL = 'medium';

    /** The hidden form field that carries the solution. */
    public const FIELD = 'captcha';

    /** How long a challenge may be solved and sent. */
    public const TTL_MINUTES = 20;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return list<string>
     */
    public function forms(): array
    {
        $forms = $this->settings->get('captcha_forms', self::FORMS);

        return array_values(array_intersect(self::FORMS, is_array($forms) ? $forms : []));
    }

    public function enabledFor(string $form): bool
    {
        return in_array($form, $this->forms(), true);
    }

    public function level(): string
    {
        $level = (string) $this->settings->get('captcha_level', self::DEFAULT_LEVEL);

        return isset(self::LEVELS[$level]) ? $level : self::DEFAULT_LEVEL;
    }

    /**
     * A new challenge for the browser.
     *
     * @return array{algorithm: string, challenge: string, salt: string, maxnumber: int, signature: string}
     */
    public function challenge(): array
    {
        $max = self::LEVELS[$this->level()];
        $salt = bin2hex(random_bytes(12)).'?expires='.(now()->getTimestamp() + self::TTL_MINUTES * 60);
        $challenge = hash('sha256', $salt.random_int(0, $max));

        return [
            'algorithm' => 'SHA-256',
            'challenge' => $challenge,
            'salt' => $salt,
            'maxnumber' => $max,
            'signature' => $this->sign($challenge),
        ];
    }

    /**
     * Checks a solution from the form (base64 JSON with challenge, salt, number
     * and signature) and uses it up, so it cannot be sent twice.
     */
    public function verify(mixed $payload): bool
    {
        if (! is_string($payload) || $payload === '' || strlen($payload) > 1000) {
            return false;
        }

        $data = json_decode((string) base64_decode($payload, true), true);
        if (! is_array($data)) {
            return false;
        }

        $challenge = $data['challenge'] ?? null;
        $salt = $data['salt'] ?? null;
        $number = $data['number'] ?? null;
        $signature = $data['signature'] ?? null;

        if (! is_string($challenge) || ! is_string($salt) || ! is_string($signature) || ! is_int($number) || $number < 0) {
            return false;
        }

        if (! preg_match('/\?expires=(\d+)$/', $salt, $m) || (int) $m[1] < now()->getTimestamp()) {
            return false;
        }

        if (! hash_equals($this->sign($challenge), $signature) || ! hash_equals($challenge, hash('sha256', $salt.$number))) {
            return false;
        }

        // Single use: the first form to send it wins.
        return Cache::add('captcha-used:'.$challenge, true, now()->addMinutes(self::TTL_MINUTES + 1));
    }

    private function sign(string $challenge): string
    {
        return hash_hmac('sha256', $challenge, (string) config('app.key'));
    }
}
