<?php

namespace App\Support;

use App\Models\User;
use App\Support\Mfa\TrustedDevices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Tracks a login that passed the password check but still owes a second
 * factor, and finishes the login once every check has passed.
 */
class LoginFlow
{
    private const SESSION_KEY = 'login.pending';

    // A pending login must be completed within this many minutes.
    private const PENDING_TTL = 10;

    public function __construct(private readonly TrustedDevices $trustedDevices) {}

    public function begin(Request $request, User $user, bool $remember): void
    {
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires' => now()->addMinutes(self::PENDING_TTL)->timestamp,
        ]);
    }

    public function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! $pending || $pending['expires'] < now()->timestamp) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        $user = User::find($pending['user_id']);

        return $user && $user->is_active ? $user : null;
    }

    /**
     * A login confirmed with a second factor stays signed in for the user's
     * MFA remember period and marks the browser as trusted for that period.
     */
    public function complete(Request $request, User $user, bool $viaMfa, ?bool $remember = null): void
    {
        $remember ??= (bool) ($request->session()->get(self::SESSION_KEY)['remember'] ?? false);
        $request->session()->forget(self::SESSION_KEY);

        $guard = Auth::guard('web');

        if ($viaMfa && $user->mfa_remember_days > 0) {
            $guard->setRememberDuration($user->mfa_remember_days * 24 * 60);
            $remember = true;
            $this->trustedDevices->trust($user, $request);
        }

        $guard->login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
    }
}
