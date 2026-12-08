<?php

namespace App\Support\Mfa;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * After a successful MFA check the browser receives a cookie that skips the
 * second factor for the user's configured number of days. The cookie holds
 * "<device id>|<random token>"; only the token's hash is stored.
 */
class TrustedDevices
{
    public function trust(User $user, Request $request): void
    {
        $days = $user->mfa_remember_days;

        if ($days < 1) {
            return;
        }

        $token = Str::random(64);

        $device = $user->trustedDevices()->create([
            'token_hash' => hash('sha256', $token),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
            'ip_address' => $request->ip(),
            'expires_at' => now()->addDays($days),
            'last_used_at' => now(),
        ]);

        Cookie::queue(Cookie::make(
            config('ticket.mfa.trust_cookie'),
            $device->id.'|'.$token,
            $days * 24 * 60,
            secure: config('session.secure'),
            httpOnly: true,
            sameSite: 'lax',
        ));
    }

    public function isTrusted(User $user, Request $request): bool
    {
        $value = (string) $request->cookie(config('ticket.mfa.trust_cookie'));

        if (! str_contains($value, '|')) {
            return false;
        }

        [$id, $token] = explode('|', $value, 2);

        $device = $user->trustedDevices()->whereKey((int) $id)->where('expires_at', '>', now())->first();

        if (! $device || ! hash_equals($device->token_hash, hash('sha256', $token))) {
            return false;
        }

        $device->forceFill(['last_used_at' => now()])->save();

        return true;
    }

    public function forgetAll(User $user): void
    {
        $user->trustedDevices()->delete();
        Cookie::queue(Cookie::forget(config('ticket.mfa.trust_cookie')));
    }

    public static function prune(): int
    {
        return TrustedDevice::where('expires_at', '<', now())->delete();
    }
}
