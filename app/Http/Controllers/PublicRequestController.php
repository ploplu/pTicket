<?php

namespace App\Http\Controllers;

use App\Portal\PortalAccess;
use App\Tickets\WebForm;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * The public request form on the landing page, usable without an account.
 *
 * Bots are kept out without third-party services: a hidden field people
 * never fill in, a minimum time between showing and sending the form, and
 * rate limits per IP address and per email address.
 */
class PublicRequestController extends Controller
{
    /** Seconds a person needs at least to fill in the form. */
    public const MIN_SECONDS = 3;

    public const PER_IP_HOUR = 5;

    public const PER_EMAIL_HOUR = 3;

    public function __construct(private readonly WebForm $form) {}

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->form->enabled(), 404);

        // Bots fill in every field; people never see this one. Pretend it worked.
        if (filled($request->input('website'))) {
            Log::info('Web form: honeypot filled, request dropped.', ['ip' => $request->ip()]);

            return $this->sent($request->input('email'));
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255'],
            'queue_id' => ['required', 'integer', Rule::in($this->form->topics()->pluck('id')->all())],
            'body' => ['required', 'string', 'max:20000'],
            'started' => ['required', 'string'],
        ]);

        try {
            $elapsed = time() - (int) Crypt::decryptString($data['started']);
        } catch (DecryptException) {
            $elapsed = -1;
        }

        if ($elapsed < self::MIN_SECONDS || $elapsed > 86400) {
            throw ValidationException::withMessages(['form' => __('landing.too_fast')]);
        }

        $ipKey = 'webform-ip:'.$request->ip();
        $emailKey = 'webform-email:'.hash('sha256', mb_strtolower($data['email']));

        foreach ([$ipKey => self::PER_IP_HOUR, $emailKey => self::PER_EMAIL_HOUR] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw ValidationException::withMessages(['form' => __('landing.too_many', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
            }
        }
        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($emailKey, 3600);

        $fields = [
            'name' => trim($data['name']),
            'email' => mb_strtolower(trim($data['email'])),
            'queue_id' => (int) $data['queue_id'],
            'body' => trim($data['body']),
        ];

        if (! $this->form->confirmationRequired()) {
            $ticket = $this->form->createTicket($fields);

            return redirect()->route('home')->with('request_status', $ticket
                ? __('landing.created', ['number' => $ticket->number, 'email' => $fields['email']])
                : __('landing.received'));
        }

        try {
            $this->form->requestConfirmation($fields, $request->ip());
        } catch (Throwable $e) {
            Log::error('Web form: confirmation mail could not be sent.', ['error' => $e->getMessage()]);

            throw ValidationException::withMessages(['form' => __('landing.mail_failed')]);
        }

        return $this->sent($fields['email']);
    }

    /**
     * The link in the mail opens a page with a button: mail scanners that
     * follow links must not confirm requests by themselves.
     */
    public function show(string $token): View
    {
        abort_unless($this->form->portalEnabled(), 404);

        return view('landing-confirm', ['pending' => $this->form->pending($token), 'token' => $token]);
    }

    public function confirm(Request $request, string $token, PortalAccess $access): RedirectResponse
    {
        abort_unless($this->form->portalEnabled(), 404);

        $pending = $this->form->pending($token);

        if (! $pending) {
            return redirect()->route('request.confirm', $token);
        }

        $ticket = $this->form->confirm($pending);

        if (! $ticket) {
            return redirect()->route('home')->with('request_status', __('landing.received'));
        }

        // Clicking the link proved the address: show the ticket like a magic link would.
        $access->grantTicket($request, $ticket->id, $ticket->customer_id);

        return redirect()->route('portal.show', $ticket)->with('status', __('landing.confirmed', ['number' => $ticket->number]));
    }

    private function sent(?string $email): RedirectResponse
    {
        return redirect()->route('home')->with('request_status', __('landing.check_mail', ['email' => (string) $email]));
    }
}
