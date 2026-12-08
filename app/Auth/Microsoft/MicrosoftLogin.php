<?php

namespace App\Auth\Microsoft;

use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Sign in with Microsoft" (OpenID Connect / OAuth 2.0 with PKCE against the
 * configured Entra ID tenant) for existing staff accounts.
 *
 * Only members of that tenant can sign in (the tenant's own endpoints are used,
 * guests are refused), and, when groups are configured, only members of one
 * of those groups (checked at every sign-in). The first sign-in matches the account by its email
 * address (the Microsoft account's mail, else its user principal name) and
 * stores the Microsoft object id; later sign-ins must come from that same
 * Microsoft account. No accounts are created here.
 */
class MicrosoftLogin
{
    private const AUTHORITY = 'https://login.microsoftonline.com/';

    private const GRAPH_ME = 'https://graph.microsoft.com/v1.0/me?$select=id,displayName,mail,userPrincipalName,userType';

    private const GRAPH_CHECK_GROUPS = 'https://graph.microsoft.com/v1.0/me/checkMemberGroups';

    private const SCOPES = 'openid profile email User.Read';

    public function __construct(
        private readonly MicrosoftSettings $config,
        private readonly Settings $settings,
    ) {}

    public function enabled(): bool
    {
        return $this->config->enabled();
    }

    /**
     * @return array{url: string, state: string, verifier: string}
     */
    public function start(): array
    {
        $state = Str::random(40);
        $verifier = Str::random(64);

        $url = self::AUTHORITY.rawurlencode($this->config->get('tenant_id')).'/oauth2/v2.0/authorize?'.http_build_query([
            'client_id' => $this->config->get('client_id'),
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri(),
            'response_mode' => 'query',
            'scope' => self::SCOPES,
            'state' => $state,
            'prompt' => 'select_account',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);

        return ['url' => $url, 'state' => $state, 'verifier' => $verifier];
    }

    public function redirectUri(): string
    {
        return route('login.microsoft.callback');
    }

    /**
     * Exchanges the code and finds the staff account.
     *
     * @return User|string the account, or the translation key of the reason it cannot sign in
     */
    public function finish(string $code, string $verifier): User|string
    {
        try {
            $token = Http::asForm()->timeout(15)->post(self::AUTHORITY.rawurlencode($this->config->get('tenant_id')).'/oauth2/v2.0/token', [
                'client_id' => $this->config->get('client_id'),
                'client_secret' => $this->config->clientSecret(),
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri(),
                'code_verifier' => $verifier,
                'scope' => self::SCOPES,
            ])->throw()->json('access_token');

            $me = Http::withToken((string) $token)->timeout(15)->get(self::GRAPH_ME)->throw()->json();
        } catch (Throwable $e) {
            Log::error('Microsoft sign-in failed.', ['error' => $e->getMessage()]);

            return 'account.microsoft_failed';
        }

        $oid = (string) ($me['id'] ?? '');
        $email = strtolower(trim((string) (($me['mail'] ?? null) ?: ($me['userPrincipalName'] ?? ''))));

        if ($oid === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->deny('account.microsoft_failed', $email, 'no_email');
        }

        if (strcasecmp((string) ($me['userType'] ?? 'Member'), 'Guest') === 0) {
            return $this->deny('account.microsoft_guest', $email, 'guest');
        }

        // Checked at every sign-in, before an account is linked: leaving the groups ends Microsoft sign-in.
        if (($groups = $this->config->groups()) !== []) {
            $memberOf = $this->memberOf((string) $token, array_column($groups, 'id'));

            if ($memberOf === null) {
                return 'account.microsoft_failed';
            }

            if ($memberOf === []) {
                return $this->deny('account.microsoft_no_group', $email, 'no_group');
            }
        }

        $user = User::where('microsoft_oid', $oid)->first();

        if (! $user) {
            $user = User::where('email', $email)->first();

            if (! $user || ! $user->isStaff()) {
                return $this->deny('account.microsoft_no_account', $email, 'no_account');
            }

            if ($user->microsoft_oid !== null) {
                return $this->deny('account.microsoft_other_account', $email, 'other_microsoft_account');
            }

            $user->forceFill(['microsoft_oid' => $oid])->save();
            app(Audit::class)->record('auth.microsoft_linked', $user, ['email' => $email], $user);
        }

        if (! $user->isStaff()) {
            return $this->deny('account.microsoft_no_account', $email, 'not_staff');
        }

        if (! $user->is_active) {
            return 'account.disabled';
        }

        if (! $user->isAdmin() && $this->settings->get('maintenance_mode', false)) {
            return 'account.maintenance';
        }

        return $user;
    }

    /**
     * Which of these groups the signed-in person belongs to, directly or through
     * nested groups (Graph checkMemberGroups; the User.Read permission is enough).
     *
     * @param  list<string>  $groupIds
     * @return list<string>|null null when Microsoft could not be asked
     */
    private function memberOf(string $token, array $groupIds): ?array
    {
        try {
            $ids = Http::withToken($token)->timeout(15)
                ->post(self::GRAPH_CHECK_GROUPS, ['groupIds' => array_values($groupIds)])
                ->throw()->json('value');
        } catch (Throwable $e) {
            Log::error('Microsoft sign-in: group check failed.', ['error' => $e->getMessage()]);

            return null;
        }

        $wanted = array_map('strtolower', $groupIds);

        return array_values(array_filter(array_map('strtolower', (array) $ids), fn ($id) => in_array($id, $wanted, true)));
    }

    private function deny(string $message, string $email, string $reason): string
    {
        app(Audit::class)->record('auth.microsoft_denied', null, ['email' => mb_substr($email, 0, 255), 'reason' => $reason]);

        return $message;
    }
}
