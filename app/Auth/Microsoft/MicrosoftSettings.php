<?php

namespace App\Auth\Microsoft;

use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;

/**
 * "Sign in with Microsoft" for staff, stored as the setting "microsoft_login":
 * the Entra ID tenant and the app registration (client id, encrypted secret).
 */
class MicrosoftSettings
{
    public const SETTING = 'microsoft_login';

    public const GUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public function __construct(private readonly Settings $settings) {}

    /** Microsoft Graph checks at most this many groups per request (checkMemberGroups). */
    public const MAX_GROUPS = 20;

    /**
     * groups: list of {id, name}: Entra ID groups whose members (also through
     * nested groups) may sign in; empty = every member of the tenant.
     *
     * @return array{enabled: bool, tenant_id: string, client_id: string, client_secret: string, groups: list<array{id: string, name: string}>}
     */
    public function all(): array
    {
        return (array) $this->settings->get(self::SETTING, []) + ['enabled' => false, 'tenant_id' => '', 'client_id' => '', 'client_secret' => '', 'groups' => []];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function groups(): array
    {
        return array_values((array) $this->get('groups'));
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function enabled(): bool
    {
        $c = $this->all();

        return (bool) $c['enabled'] && $c['tenant_id'] !== '' && $c['client_id'] !== '' && $c['client_secret'] !== '';
    }

    public function clientSecret(): string
    {
        $stored = (string) $this->get('client_secret');

        return $stored === '' ? '' : Crypt::decryptString($stored);
    }

    public function hasClientSecret(): bool
    {
        return (string) $this->get('client_secret') !== '';
    }

    /**
     * @param  array{enabled: bool, tenant_id: string, client_id: string, client_secret: ?string, groups?: list<array{id: string, name: string}>}  $values  client_secret: null keeps the stored one
     */
    public function save(array $values): void
    {
        $values['client_secret'] = $values['client_secret'] === null
            ? (string) $this->get('client_secret')
            : Crypt::encryptString($values['client_secret']);

        $this->settings->set(self::SETTING, $values);
    }
}
