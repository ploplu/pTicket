<?php

namespace App\Mail\OAuth;

use App\Models\MailAccount;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Google;
use League\OAuth2\Client\Token\AccessTokenInterface;
use RuntimeException;
use TheNetworg\OAuth2\Client\Provider\Azure;

/**
 * OAuth 2.0 (XOAUTH2) for Microsoft 365 and Google mailboxes.
 *
 * The admin registers an app with the provider, stores client id/secret
 * (and tenant for Microsoft) on the mail account and runs the consent flow
 * once; the refresh token is then used to keep the access token fresh.
 */
class OAuthTokens
{
    public const SCOPES = [
        'microsoft' => [
            'offline_access',
            'https://outlook.office.com/IMAP.AccessAsUser.All',
            'https://outlook.office.com/SMTP.Send',
        ],
        'google' => ['https://mail.google.com/'],
    ];

    public function provider(MailAccount $account, ?string $redirectUri = null): AbstractProvider
    {
        $options = [
            'clientId' => $account->credential('client_id'),
            'clientSecret' => $account->credential('client_secret'),
            'redirectUri' => $redirectUri ?? route('mail.oauth.callback'),
        ];

        return match ($account->oauth_provider) {
            'microsoft' => new Azure($options + [
                'tenant' => $account->credential('tenant') ?: 'common',
                'defaultEndPointVersion' => Azure::ENDPOINT_VERSION_2_0,
                'scopes' => self::SCOPES['microsoft'],
            ]),
            'google' => new Google($options + ['accessType' => 'offline']),
            default => throw new RuntimeException('Unknown OAuth provider for mail account '.$account->id),
        };
    }

    public function authorizationUrl(MailAccount $account, string $state): string
    {
        $provider = $this->provider($account);

        return $provider->getAuthorizationUrl([
            'state' => $state,
            'scope' => self::SCOPES[$account->oauth_provider],
            'prompt' => 'consent',
            'access_type' => 'offline',
            // The SMTP user signs in (for a shared mailbox: the delegate, not the shared address).
            'login_hint' => $account->smtp_username ?: ($account->imap_username ?: $account->email),
        ]);
    }

    public function exchangeCode(MailAccount $account, string $code): void
    {
        $token = $this->provider($account)->getAccessToken('authorization_code', [
            'code' => $code,
            'scope' => implode(' ', self::SCOPES[$account->oauth_provider]),
        ]);

        $this->store($account, $token);
    }

    /**
     * A valid access token, refreshed when it expires within a minute.
     */
    public function accessToken(MailAccount $account): string
    {
        $expiresAt = (int) $account->credential('expires_at');

        if ($account->credential('access_token') && $expiresAt > now()->addMinute()->timestamp) {
            return $account->credential('access_token');
        }

        $refreshToken = $account->credential('refresh_token');

        if (! $refreshToken) {
            throw new RuntimeException("Mail account {$account->name} is not connected: run the OAuth consent first.");
        }

        $token = $this->provider($account)->getAccessToken('refresh_token', [
            'refresh_token' => $refreshToken,
            'scope' => implode(' ', self::SCOPES[$account->oauth_provider]),
        ]);

        $this->store($account, $token);

        return $token->getToken();
    }

    private function store(MailAccount $account, AccessTokenInterface $token): void
    {
        $account->credentials = array_merge($account->credentials ?? [], [
            'access_token' => $token->getToken(),
            // Providers may rotate the refresh token; keep the old one if none was returned.
            'refresh_token' => $token->getRefreshToken() ?: $account->credential('refresh_token'),
            'expires_at' => $token->getExpires() ?? now()->addHour()->timestamp,
        ]);
        $account->save();
    }
}
