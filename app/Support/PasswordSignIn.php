<?php

namespace App\Support;

use App\Auth\Directory\DirectoryLogin;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * First sign-in step, shared by the login page and the Thunderbird add-on:
 * the password (or directory) check with its throttling, then the account checks.
 * Errors are thrown on the "email" field.
 */
class PasswordSignIn
{
    public function __construct(
        private readonly DirectoryLogin $directory,
        private readonly Settings $settings,
        private readonly LocalLogin $localLogin,
    ) {}

    public function check(string $login, string $password, string $ip): User
    {
        $throttleKey = 'login:'.Str::lower($login).'|'.$ip;

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            app(Audit::class)->record('auth.throttled', null, ['email' => Str::limit($login, 255, '')]);
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        $user = $this->directory->accountFor($login) ?? User::where('email', $login)->first();

        if ($user?->usesDirectory() || (! $user && $this->directory->enabled())) {
            // Directory accounts, and people unknown here, are checked against the directory.
            $result = $this->directory->attempt($login, $password);
            $user = $result instanceof User ? $result : null;
            $passwordOk = $user !== null;

            if ($result === DirectoryLogin::DENIED) {
                RateLimiter::hit($throttleKey, 60);

                throw ValidationException::withMessages(['email' => __('account.directory_denied')]);
            }
        } else {
            // Hash a dummy value for unknown users so response times do not reveal which emails exist.
            $passwordOk = Hash::check($password, $user?->password ?? '$2y$12$'.str_repeat('a', 53));
        }

        if (! $user || (! $user->password && ! $user->usesDirectory()) || ! $passwordOk) {
            RateLimiter::hit($throttleKey, 60);
            app(Audit::class)->record('auth.failed', $user, ['email' => Str::limit($login, 255, '')]);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($throttleKey);

        if (! $this->localLogin->allows($user)) {
            app(Audit::class)->record('auth.local_disabled', $user, ['email' => Str::limit($login, 255, '')]);

            throw ValidationException::withMessages(['email' => __('account.local_login_disabled')]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => __('account.disabled')]);
        }

        if (! $user->isAdmin() && $this->settings->get('maintenance_mode', false)) {
            throw ValidationException::withMessages(['email' => __('account.maintenance')]);
        }

        return $user;
    }
}
