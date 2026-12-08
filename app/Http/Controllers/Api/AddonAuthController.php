<?php

namespace App\Http\Controllers\Api;

use App\Auth\Microsoft\AddonHandoff;
use App\Auth\Microsoft\MicrosoftLogin;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\User;
use App\Support\Audit;
use App\Support\Mfa\EmailCode;
use App\Support\Mfa\Totp;
use App\Support\PasswordSignIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Sign-in from the Thunderbird add-on. Agents use their helpdesk password (or
 * directory login) and their second factor, like on the login page, or sign in
 * with Microsoft in the browser (AddonHandoff); the add-on then gets an API key
 * of its own that acts as the agent. Signing out revokes it.
 */
class AddonAuthController extends Controller
{
    // A sign-in waiting for its code must be finished within this many minutes.
    private const PENDING_TTL = 10;

    public function __construct(
        private readonly Totp $totp,
        private readonly EmailCode $emailCode,
    ) {}

    public function login(Request $request, PasswordSignIn $signIn): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1000'],
            'device' => ['nullable', 'string', 'max:60'],
        ]);

        $user = $signIn->check($data['email'], $data['password'], (string) $request->ip());

        if (! $user->isStaff()) {
            throw ValidationException::withMessages(['email' => __('account.addon_staff_only')]);
        }

        if (! $user->mfa_enabled) {
            return $this->signedIn($user, $data['device'] ?? null, viaMfa: false);
        }

        if (! $user->mfa_method) {
            // Enrolment needs the QR code or the e-mail round trip of the login page.
            throw ValidationException::withMessages(['email' => __('account.addon_mfa_setup')]);
        }

        $token = Str::random(40);
        Cache::put($this->pendingKey($token), ['user_id' => $user->id, 'device' => $data['device'] ?? null], now()->addMinutes(self::PENDING_TTL));

        if ($user->mfa_method === 'email') {
            $this->emailCode->send($user);
        }

        return response()->json(['status' => 'mfa', 'method' => $user->mfa_method, 'token' => $token]);
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:10'],
        ]);
        [$user, $pending] = $this->pending($data['token']);

        $key = "mfa:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, config('ticket.mfa.max_attempts'))) {
            throw ValidationException::withMessages(['code' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $valid = match ($user->mfa_method) {
            'totp' => $this->totp->verify($user, (string) $user->totp_secret, $data['code']),
            'email' => $this->emailCode->verify($user, $data['code']),
            default => false,
        };

        if (! $valid) {
            RateLimiter::hit($key, 300);
            app(Audit::class)->record('auth.mfa_failed', $user, ['client' => ApiKey::CLIENT_THUNDERBIRD], $user);

            throw ValidationException::withMessages(['code' => __('account.mfa_invalid')]);
        }

        RateLimiter::clear($key);
        Cache::forget($this->pendingKey($data['token']));

        return $this->signedIn($user, $pending['device'], viaMfa: true);
    }

    public function resend(Request $request): JsonResponse
    {
        [$user] = $this->pending((string) $request->validate(['token' => ['required', 'string', 'max:100']])['token']);
        $key = "mfa-resend:{$user->id}";

        if ($user->mfa_method === 'email' && ! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 300);
            $this->emailCode->send($user);
        }

        return response()->json(['message' => __('account.mfa_code_sent')]);
    }

    /** What the sign-in form offers on this helpdesk. */
    public function config(MicrosoftLogin $microsoft): JsonResponse
    {
        return response()->json(['microsoft' => $microsoft->enabled()]);
    }

    /**
     * Starts a Microsoft sign-in: the add-on opens `url` in the browser, shows
     * `check` and polls with `token` until the browser sign-in is done.
     */
    public function microsoftStart(Request $request, MicrosoftLogin $microsoft, AddonHandoff $handoff): JsonResponse
    {
        if (! $microsoft->enabled()) {
            throw ValidationException::withMessages(['email' => __('account.microsoft_disabled')]);
        }

        $device = trim(strip_tags((string) ($request->validate(['device' => ['nullable', 'string', 'max:60']])['device'] ?? '')));
        $start = $handoff->start($device !== '' ? $device : null);

        return response()->json([
            'token' => $start['token'],
            'check' => $start['check'],
            'url' => route('login.microsoft.addon', $start['code']),
            'expires_in' => AddonHandoff::TTL_MINUTES * 60,
        ]);
    }

    public function microsoftPoll(Request $request, AddonHandoff $handoff): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'max:100']])['token'];
        $pending = $handoff->poll($token);

        if (! $pending) {
            throw ValidationException::withMessages(['token' => __('account.login_expired')]);
        }

        if ($pending['error']) {
            $handoff->forget($token);

            throw ValidationException::withMessages(['email' => __($pending['error'])]);
        }

        if (! $pending['user_id']) {
            return response()->json(['status' => 'pending']);
        }

        $handoff->forget($token);
        $user = User::find($pending['user_id']);

        if (! $user || ! $user->is_active || ! $user->isStaff()) {
            throw ValidationException::withMessages(['email' => __('account.addon_staff_only')]);
        }

        return $this->signedIn($user, $pending['device'], viaMfa: false, method: 'microsoft');
    }

    /**
     * Signs the calling key out. Keys an admin created are left alone: the add-on just forgets them.
     */
    public function logout(Request $request): Response
    {
        /** @var ApiKey $key */
        $key = $request->attributes->get('api_key');

        if ($key->client === ApiKey::CLIENT_THUNDERBIRD) {
            $key->revoke();
            app(Audit::class)->record('auth.addon_logout', $key, ['prefix' => $key->key_prefix]);
        }

        return response()->noContent();
    }

    private function signedIn(User $user, ?string $device, bool $viaMfa, string $method = 'password'): JsonResponse
    {
        $device = trim(strip_tags((string) $device));
        [$key, $plain] = ApiKey::generate(
            $user,
            'Thunderbird'.($device !== '' ? " ({$device})" : ''),
            ApiKey::SCOPES,
            client: ApiKey::CLIENT_THUNDERBIRD,
        );

        $user->forceFill(['last_login_at' => now()])->save();
        app(Audit::class)->record('auth.addon_login', $key, ['prefix' => $key->key_prefix, 'mfa' => $viaMfa] + ($method !== 'password' ? ['method' => $method] : []), $user);

        return response()->json([
            'status' => 'signed_in',
            'key' => $plain,
            'user' => $user->only(['id', 'name', 'email']),
        ], 201);
    }

    /**
     * @return array{0: User, 1: array{user_id: int, device: ?string}}
     */
    private function pending(string $token): array
    {
        $pending = Cache::get($this->pendingKey($token));
        $user = $pending ? User::find($pending['user_id']) : null;

        if (! $user || ! $user->is_active || ! $user->mfa_method) {
            throw ValidationException::withMessages(['token' => __('account.login_expired')]);
        }

        return [$user, $pending];
    }

    private function pendingKey(string $token): string
    {
        return 'addon-login.'.hash('sha256', $token);
    }
}
