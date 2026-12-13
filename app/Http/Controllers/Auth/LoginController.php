<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Directory\DirectoryLogin;
use App\Auth\Microsoft\MicrosoftLogin;
use App\Http\Controllers\Controller;
use App\Support\LocalLogin;
use App\Support\LoginFlow;
use App\Support\Mfa\TrustedDevices;
use App\Support\PasswordSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(DirectoryLogin $directory, MicrosoftLogin $microsoft, LocalLogin $local): View
    {
        return view('auth.login', [
            'directory' => $directory->enabled(),
            'microsoft' => $microsoft->enabled(),
            // Without it only the Microsoft button is left.
            'password' => $local->formNeeded(),
        ]);
    }

    public function store(Request $request, LoginFlow $flow, TrustedDevices $trustedDevices, PasswordSignIn $signIn, DirectoryLogin $directory): RedirectResponse
    {
        // With directory sign-in, people may type their directory username instead of an email.
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255', ...($directory->enabled() ? [] : ['email'])],
            'password' => ['required', 'string', 'max:1000'],
        ]);

        $user = $signIn->check($credentials['email'], $credentials['password'], (string) $request->ip());

        $remember = $request->boolean('remember');

        if (! $user->mfa_enabled) {
            $flow->complete($request, $user, viaMfa: false, remember: $remember);

            return redirect()->intended(route('home'));
        }

        if ($user->mfa_method && $trustedDevices->isTrusted($user, $request)) {
            $flow->complete($request, $user, viaMfa: true);

            return redirect()->intended(route('home'));
        }

        $flow->begin($request, $user, $remember);

        return redirect()->route($user->mfa_method ? 'mfa.challenge' : 'mfa.setup');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
