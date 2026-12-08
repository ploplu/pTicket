<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\OAuth\OAuthTokens;
use App\Models\MailAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Connects an OAuth mail account: redirects the admin to Microsoft/Google for
 * consent and stores the returned tokens. Started from the mail account page.
 */
class MailOAuthController extends Controller
{
    public function __construct(private readonly OAuthTokens $tokens) {}

    public function redirect(Request $request, MailAccount $account): RedirectResponse
    {
        abort_unless($account->usesOAuth() && $account->oauth_provider, 404);

        $state = Str::random(40);
        $request->session()->put('mail_oauth', ['state' => $state, 'account_id' => $account->id]);

        return redirect()->away($this->tokens->authorizationUrl($account, $state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $pending = $request->session()->pull('mail_oauth');

        if (! $pending || ! hash_equals($pending['state'], (string) $request->query('state'))) {
            abort(400, 'Invalid OAuth state.');
        }

        $account = MailAccount::findOrFail($pending['account_id']);

        if ($error = $request->query('error')) {
            return redirect()->route('admin.mail-accounts.edit', $account)->withErrors(['test' => __('admin.mail.oauth_refused', ['error' => $error])]);
        }

        try {
            $this->tokens->exchangeCode($account, (string) $request->query('code'));
        } catch (Throwable $e) {
            Log::error('Mail OAuth exchange failed.', ['account' => $account->id, 'error' => $e->getMessage()]);

            return redirect()->route('admin.mail-accounts.edit', $account)->withErrors(['test' => __('admin.mail.oauth_failed', ['error' => $e->getMessage()])]);
        }

        return redirect()->route('admin.mail-accounts.edit', $account)->with('status', __('admin.mail.oauth_ok', ['name' => $account->name]));
    }
}
