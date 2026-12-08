<?php

namespace App\Http\Controllers\Auth;

use App\Auth\Microsoft\AddonHandoff;
use App\Auth\Microsoft\MicrosoftLogin;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\LoginFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "Sign in with Microsoft" for staff: from the login page, and for the
 * Thunderbird add-on (the add-on opens /login/microsoft/addon/{code} in the
 * browser; see AddonHandoff). Microsoft's own MFA replaces the helpdesk's
 * second factor here.
 */
class MicrosoftLoginController extends Controller
{
    private const SESSION_KEY = 'microsoft_login';

    public function __construct(private readonly MicrosoftLogin $microsoft) {}

    public function redirect(Request $request): RedirectResponse
    {
        abort_unless($this->microsoft->enabled(), 404);

        return $this->toMicrosoft($request, null);
    }

    /** The page the add-on opens: shows the check number before going to Microsoft. */
    public function addon(string $code, AddonHandoff $handoff): View
    {
        abort_unless($this->microsoft->enabled(), 404);

        return view('auth.microsoft-addon', ['pending' => $handoff->forCode($code), 'code' => $code]);
    }

    public function addonContinue(Request $request, string $code, AddonHandoff $handoff): RedirectResponse
    {
        abort_unless($this->microsoft->enabled() && $handoff->forCode($code), 404);

        return $this->toMicrosoft($request, $code);
    }

    public function callback(Request $request, LoginFlow $flow, AddonHandoff $handoff): RedirectResponse|View
    {
        $pending = $request->session()->pull(self::SESSION_KEY);

        if (! $pending || ! hash_equals($pending['state'], (string) $request->query('state'))) {
            return redirect()->route('login')->withErrors(['email' => __('account.microsoft_expired')]);
        }

        $result = $request->query('error') || ! $request->query('code')
            ? 'account.microsoft_cancelled'
            : $this->microsoft->finish((string) $request->query('code'), $pending['verifier']);

        if ($pending['addon']) {
            $handoff->complete($pending['addon'], $result instanceof User ? $result->id : null, $result instanceof User ? null : $result);

            return view('auth.microsoft-addon-done', ['user' => $result instanceof User ? $result : null, 'error' => $result instanceof User ? null : __($result)]);
        }

        if (! $result instanceof User) {
            return redirect()->route('login')->withErrors(['email' => __($result)]);
        }

        $flow->complete($request, $result, viaMfa: false, remember: false);
        app(Audit::class)->record('auth.microsoft_login', $result, [], $result);

        return redirect()->intended(route('home'));
    }

    private function toMicrosoft(Request $request, ?string $addonCode): RedirectResponse
    {
        $start = $this->microsoft->start();
        $request->session()->put(self::SESSION_KEY, ['state' => $start['state'], 'verifier' => $start['verifier'], 'addon' => $addonCode]);

        return redirect()->away($start['url']);
    }
}
