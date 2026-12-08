<?php

namespace App\Support\Mfa;

use App\Models\User;
use App\Notifications\MfaCodeNotification;
use Illuminate\Support\Facades\Cache;

/**
 * Six-digit codes sent by email. Only a hash is kept, the code expires after
 * a few minutes and is discarded after too many wrong guesses.
 */
class EmailCode
{
    public function send(User $user): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $ttl = config('ticket.mfa.email_code_ttl');

        Cache::put($this->key($user), [
            'hash' => hash_hmac('sha256', $code, config('app.key')),
            'attempts' => 0,
        ], now()->addMinutes($ttl));

        $user->notify(new MfaCodeNotification($code, $ttl));
    }

    public function verify(User $user, string $code): bool
    {
        $entry = Cache::get($this->key($user));

        if (! $entry) {
            return false;
        }

        $code = preg_replace('/\s+/', '', $code);

        if (hash_equals($entry['hash'], hash_hmac('sha256', $code, config('app.key')))) {
            Cache::forget($this->key($user));

            return true;
        }

        if (++$entry['attempts'] >= config('ticket.mfa.max_attempts')) {
            Cache::forget($this->key($user));
        } else {
            Cache::put($this->key($user), $entry, now()->addMinutes(config('ticket.mfa.email_code_ttl')));
        }

        return false;
    }

    public function pending(User $user): bool
    {
        return Cache::has($this->key($user));
    }

    private function key(User $user): string
    {
        return "mfa.email.{$user->id}";
    }
}
