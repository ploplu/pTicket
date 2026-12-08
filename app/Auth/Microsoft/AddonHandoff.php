<?php

namespace App\Auth\Microsoft;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Hands a Microsoft sign-in made in the browser over to the Thunderbird add-on.
 *
 * The add-on starts it and gets two secrets: a poll token it keeps for itself,
 * and a link (with a separate code) that it opens in the browser. The browser
 * page shows a short check number that the add-on shows too, so a link sent
 * by someone else is noticed before signing in. After the Microsoft sign-in
 * the poll token is approved for that account; the add-on's next poll gets its key.
 */
class AddonHandoff
{
    public const TTL_MINUTES = 10;

    /**
     * @return array{token: string, code: string, check: string}
     */
    public function start(?string $device): array
    {
        $token = Str::random(48);
        $code = Str::random(32);
        $check = (string) random_int(1000, 9999);

        Cache::put($this->pollKey($token), ['device' => $device, 'check' => $check, 'user_id' => null, 'error' => null], now()->addMinutes(self::TTL_MINUTES));
        Cache::put($this->codeKey($code), hash('sha256', $token), now()->addMinutes(self::TTL_MINUTES));

        return ['token' => $token, 'code' => $code, 'check' => $check];
    }

    /**
     * The pending sign-in behind a browser link.
     *
     * @return array{device: ?string, check: string, user_id: ?int, error: ?string}|null
     */
    public function forCode(string $code): ?array
    {
        $hash = Cache::get($this->codeKey($code));

        return $hash ? Cache::get('addon-ms.poll.'.$hash) : null;
    }

    /** Records the outcome of the browser sign-in: an account id, or an error message key. */
    public function complete(string $code, ?int $userId, ?string $error = null): void
    {
        $hash = Cache::pull($this->codeKey($code));
        $pending = $hash ? Cache::get('addon-ms.poll.'.$hash) : null;

        if ($pending) {
            Cache::put('addon-ms.poll.'.$hash, ['user_id' => $userId, 'error' => $error] + $pending, now()->addMinutes(self::TTL_MINUTES));
        }
    }

    /**
     * @return array{device: ?string, check: string, user_id: ?int, error: ?string}|null null when unknown or expired
     */
    public function poll(string $token): ?array
    {
        return Cache::get($this->pollKey($token));
    }

    public function forget(string $token): void
    {
        Cache::forget($this->pollKey($token));
    }

    private function pollKey(string $token): string
    {
        return 'addon-ms.poll.'.hash('sha256', $token);
    }

    private function codeKey(string $code): string
    {
        return 'addon-ms.code.'.hash('sha256', $code);
    }
}
