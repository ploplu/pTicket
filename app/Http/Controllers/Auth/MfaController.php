<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\LoginFlow;
use App\Support\Mfa\EmailCode;
use App\Support\Mfa\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Second login step: enrolment (first login) and the code challenge.
 * Every action requires a pending login started by LoginController.
 */
class MfaController extends Controller
{
    public function __construct(
        private readonly LoginFlow $flow,
        private readonly Totp $totp,
        private readonly EmailCode $emailCode,
    ) {}

    public function challenge(Request $request): View|RedirectResponse
    {
        $user = $this->flow->pendingUser($request);

        if (! $user) {
            return redirect()->route('login');
        }

        if (! $user->mfa_method) {
            return redirect()->route('mfa.setup');
        }

        if ($user->mfa_method === 'email' && ! $this->emailCode->pending($user)) {
            $this->emailCode->send($user);
        }

        return view('auth.mfa-challenge', ['method' => $user->mfa_method]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->requirePending($request);
        $code = $this->validatedCode($request, $user);

        $valid = match ($user->mfa_method) {
            'totp' => $this->totp->verify($user, (string) $user->totp_secret, $code),
            'email' => $this->emailCode->verify($user, $code),
            default => false,
        };

        if (! $valid) {
            $this->fail($user);
        }

        return $this->finish($request, $user);
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $this->requirePending($request);
        $key = "mfa-resend:{$user->id}";

        if ($user->mfa_method === 'email' && ! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 300);
            $this->emailCode->send($user);
        }

        return back()->with('status', __('account.mfa_code_sent'));
    }

    public function setup(Request $request): View|RedirectResponse
    {
        $user = $this->flow->pendingUser($request);

        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->mfa_method) {
            return redirect()->route('mfa.challenge');
        }

        $secret = $request->session()->get('mfa.setup_secret');

        if (! $secret) {
            $secret = $this->totp->generateSecret();
            $request->session()->put('mfa.setup_secret', $secret);
        }

        return view('auth.mfa-setup', [
            'secret' => $secret,
            'qrCode' => $this->totp->qrCodeSvg($user, $secret),
            'emailSent' => $this->emailCode->pending($user),
        ]);
    }

    public function setupTotp(Request $request): RedirectResponse
    {
        $user = $this->requirePendingEnrolment($request);
        $secret = (string) $request->session()->get('mfa.setup_secret');
        $code = $this->validatedCode($request, $user);

        if (! $secret || ! $this->totp->verify($user, $secret, $code)) {
            $this->fail($user);
        }

        $user->forceFill(['mfa_method' => 'totp', 'totp_secret' => $secret])->save();
        $request->session()->forget('mfa.setup_secret');

        return $this->finish($request, $user);
    }

    public function sendSetupEmail(Request $request): RedirectResponse
    {
        $user = $this->requirePendingEnrolment($request);
        $key = "mfa-resend:{$user->id}";

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 300);
            $this->emailCode->send($user);
        }

        return redirect()->route('mfa.setup')->with('status', __('account.mfa_code_sent'));
    }

    public function setupEmail(Request $request): RedirectResponse
    {
        $user = $this->requirePendingEnrolment($request);
        $code = $this->validatedCode($request, $user);

        if (! $this->emailCode->verify($user, $code)) {
            $this->fail($user);
        }

        $user->forceFill(['mfa_method' => 'email', 'totp_secret' => null])->save();
        $request->session()->forget('mfa.setup_secret');

        return $this->finish($request, $user);
    }

    private function finish(Request $request, User $user): RedirectResponse
    {
        RateLimiter::clear("mfa:{$user->id}");
        $this->flow->complete($request, $user, viaMfa: true);

        return redirect()->intended(route('home'));
    }

    private function requirePending(Request $request): User
    {
        $user = $this->flow->pendingUser($request);

        if (! $user) {
            throw ValidationException::withMessages(['email' => __('account.login_expired')])->redirectTo(route('login'));
        }

        return $user;
    }

    private function requirePendingEnrolment(Request $request): User
    {
        $user = $this->requirePending($request);
        abort_if($user->mfa_method !== null, 403);

        return $user;
    }

    private function validatedCode(Request $request, User $user): string
    {
        $key = "mfa:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, config('ticket.mfa.max_attempts'))) {
            throw ValidationException::withMessages([
                'code' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        return $request->validate(['code' => ['required', 'string', 'max:10']])['code'];
    }

    private function fail(User $user): never
    {
        RateLimiter::hit("mfa:{$user->id}", 300);
        app(\App\Support\Audit::class)->record('auth.mfa_failed', $user, [], $user);

        throw ValidationException::withMessages(['code' => __('account.mfa_invalid')]);
    }
}
