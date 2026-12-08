<?php

namespace App\Auth\Directory;

use App\Support\Settings;
use Illuminate\Support\Facades\Crypt;

/**
 * Sign-in through Active Directory or another LDAP directory, stored as the
 * setting "directory". The service account's password is stored encrypted.
 *
 * mappings: list of {group_dn, role_id, group_ids}: members of group_dn may
 * sign in, get that role and those helpdesk groups. The first matching
 * mapping (in this order) decides the role; helpdesk groups add up.
 */
class DirectorySettings
{
    public const SETTING = 'directory';

    /** Defaults per directory type. */
    public const PRESETS = [
        'ad' => [
            'port' => 636, 'encryption' => 'ldaps',
            'user_filter' => '(&(objectCategory=person)(objectClass=user))',
            'login_attribute' => 'sAMAccountName', 'email_attribute' => 'mail', 'name_attribute' => 'displayName',
        ],
        'ldap' => [
            'port' => 636, 'encryption' => 'ldaps',
            'user_filter' => '(objectClass=inetOrgPerson)',
            'login_attribute' => 'uid', 'email_attribute' => 'mail', 'name_attribute' => 'cn',
        ],
    ];

    public const ENCRYPTIONS = ['ldaps', 'starttls', 'none'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return (array) $this->settings->get(self::SETTING, []) + ['enabled' => false, 'type' => 'ad', 'host' => '', 'base_dn' => '', 'bind_dn' => '', 'mappings' => []] + self::PRESETS['ad'];
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function enabled(): bool
    {
        return (bool) $this->get('enabled') && $this->get('host') !== '' && $this->mappings() !== [];
    }

    public function bindPassword(): string
    {
        $stored = (string) $this->get('bind_password', '');

        return $stored === '' ? '' : Crypt::decryptString($stored);
    }

    public function hasBindPassword(): bool
    {
        return (string) $this->get('bind_password', '') !== '';
    }

    /**
     * @return list<array{group_dn: string, role_id: int, group_ids: list<int>}>
     */
    public function mappings(): array
    {
        return array_values((array) $this->get('mappings', []));
    }

    /**
     * @param  array<string, mixed>  $values  bind_password: null keeps the stored one
     */
    public function save(array $values): void
    {
        $current = (array) $this->settings->get(self::SETTING, []);
        $values['bind_password'] = $values['bind_password'] === null
            ? ($current['bind_password'] ?? '')
            : ($values['bind_password'] === '' ? '' : Crypt::encryptString($values['bind_password']));

        $this->settings->set(self::SETTING, $values);
    }
}
