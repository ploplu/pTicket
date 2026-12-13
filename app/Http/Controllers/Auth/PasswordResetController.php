<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LocalLogin;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request, LocalLogin $local): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        // Directory accounts have no local password to reset (the directory manages it),
        // and nobody gets one where sign-in with a local password is switched off.
        $user = User::where('email', $request->input('email'))->first();
        if ($user && ! $user->usesDirectory() && $local->allows($user)) {
            Password::sendResetLink($request->only('email'));
        }

        // Same answer whether or not the address exists, so accounts cannot be enumerated.
        return back()->with('status', __('account.reset_link_sent'));
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function update(Request $request, LocalLogin $local): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(12)->letters()->mixedCase()->numbers()],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) use ($local) {
                abort_if($user->usesDirectory(), 403, __('account.directory_password'));
                abort_unless($local->allows($user), 403, __('account.local_login_disabled'));

                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // A new password invalidates every remembered browser.
                $user->trustedDevices()->delete();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __($status)]);
        }

        // No automatic sign-in: the user still has to pass MFA.
        return redirect()->route('login')->with('status', __($status));
    }
}
