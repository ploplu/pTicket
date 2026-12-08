<?php

namespace App\Auth\Directory;

use LDAP\Connection;

/**
 * Active Directory / LDAP through PHP's ldap extension.
 *
 * Sign-in: bind with the service account, find exactly one person whose login
 * attribute or email equals what was typed, then bind as that person with the
 * typed password. Group membership is read with the service account: on AD
 * with the "in chain" rule, so nested groups count; elsewhere from memberOf
 * and from group entries listing the person (member, uniqueMember, memberUid).
 * Every value put into a filter is escaped.
 */
class LdapDirectory implements Directory
{
    /** AD: LDAP_MATCHING_RULE_IN_CHAIN, membership through nested groups. */
    private const IN_CHAIN = '1.2.840.113556.1.4.1941';

    public function __construct(private readonly DirectorySettings $config) {}

    public function authenticate(string $login, string $password, array $groupDns): ?DirectoryUser
    {
        // An empty password is an "unauthenticated bind", which many servers accept as success.
        if (trim($login) === '' || $password === '') {
            return null;
        }

        $ldap = $this->connect();

        try {
            $this->bindService($ldap);

            $login = trim($login);
            $escaped = ldap_escape($login, '', LDAP_ESCAPE_FILTER);
            $loginAttribute = $this->attribute('login_attribute');
            $emailAttribute = $this->attribute('email_attribute');
            $nameAttribute = $this->attribute('name_attribute');
            $filter = '(&'.$this->config->get('user_filter', '(objectClass=*)').'(|('.$loginAttribute.'='.$escaped.')('.$emailAttribute.'='.$escaped.')))';

            $result = @ldap_search($ldap, (string) $this->config->get('base_dn'), $filter, [$loginAttribute, $emailAttribute, $nameAttribute, 'memberOf'], 0, 2);
            if ($result === false) {
                throw new DirectoryException(__('admin.directory.errors.search', ['error' => ldap_error($ldap)]));
            }

            $entries = ldap_get_entries($ldap, $result);
            if (($entries['count'] ?? 0) !== 1) {
                return null; // unknown, or ambiguous: never guess who is signing in
            }

            $entry = $entries[0];
            $dn = (string) $entry['dn'];

            if (! @ldap_bind($ldap, $dn, $password)) {
                return null;
            }

            // Read groups with the service account again (the person may not be allowed to).
            $this->bindService($ldap);
            $username = $this->first($entry, $loginAttribute) ?: $login;

            return new DirectoryUser(
                dn: $dn,
                username: $username,
                email: strtolower($this->first($entry, $emailAttribute)),
                name: $this->first($entry, $nameAttribute) ?: $username,
                groups: $this->memberships($ldap, $dn, $username, $entry, $groupDns),
            );
        } finally {
            @ldap_unbind($ldap);
        }
    }

    public function test(): string
    {
        $ldap = $this->connect();

        try {
            $this->bindService($ldap);
            $base = (string) $this->config->get('base_dn');
            $result = @ldap_read($ldap, $base, '(objectClass=*)', ['dn']);
            if ($result === false) {
                throw new DirectoryException(__('admin.directory.errors.base_dn', ['error' => ldap_error($ldap)]));
            }

            return __('admin.directory.test_ok', ['host' => $this->config->get('host'), 'base' => $base]);
        } finally {
            @ldap_unbind($ldap);
        }
    }

    private function connect(): Connection
    {
        if (! function_exists('ldap_connect')) {
            throw new DirectoryException(__('admin.directory.errors.extension'));
        }

        $encryption = (string) $this->config->get('encryption', 'ldaps');
        $scheme = $encryption === 'ldaps' ? 'ldaps' : 'ldap';
        $port = (int) $this->config->get('port', $encryption === 'ldaps' ? 636 : 389);

        // Certificates are always checked: a man in the middle would otherwise read every password.
        ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND);

        $ldap = @ldap_connect($scheme.'://'.$this->config->get('host').':'.$port);
        if (! $ldap) {
            throw new DirectoryException(__('admin.directory.errors.connect', ['error' => 'invalid host']));
        }

        ldap_set_option($ldap, LDAP_OPT_PROTOCOL_VERSION, 3);
        ldap_set_option($ldap, LDAP_OPT_REFERRALS, 0);
        ldap_set_option($ldap, LDAP_OPT_NETWORK_TIMEOUT, 5);
        ldap_set_option($ldap, LDAP_OPT_TIMELIMIT, 10);

        if ($encryption === 'starttls' && ! @ldap_start_tls($ldap)) {
            throw new DirectoryException(__('admin.directory.errors.connect', ['error' => ldap_error($ldap)]));
        }

        return $ldap;
    }

    private function bindService(Connection $ldap): void
    {
        $dn = (string) $this->config->get('bind_dn');
        $ok = $dn === '' ? @ldap_bind($ldap) : @ldap_bind($ldap, $dn, $this->config->bindPassword());

        if (! $ok) {
            throw new DirectoryException(__('admin.directory.errors.bind', ['error' => ldap_error($ldap)]));
        }
    }

    /**
     * @param  array<string|int, mixed>  $entry
     * @param  list<string>  $groupDns
     * @return list<string>
     */
    private function memberships(Connection $ldap, string $dn, string $username, array $entry, array $groupDns): array
    {
        $wanted = array_map('strtolower', $groupDns);
        $found = [];

        if ($this->config->get('type') === 'ad') {
            foreach ($groupDns as $group) {
                $filter = '(&(distinguishedName='.ldap_escape($dn, '', LDAP_ESCAPE_FILTER).')(memberOf:'.self::IN_CHAIN.':='.ldap_escape($group, '', LDAP_ESCAPE_FILTER).'))';
                $result = @ldap_search($ldap, (string) $this->config->get('base_dn'), $filter, ['dn'], 0, 1);
                if ($result !== false && ldap_count_entries($ldap, $result) > 0) {
                    $found[] = strtolower($group);
                }
            }

            return array_values(array_unique($found));
        }

        for ($i = 0; $i < (int) ($entry['memberof']['count'] ?? 0); $i++) {
            $found[] = strtolower((string) $entry['memberof'][$i]);
        }

        $member = ldap_escape($dn, '', LDAP_ESCAPE_FILTER);
        $filter = '(|(member='.$member.')(uniqueMember='.$member.')(memberUid='.ldap_escape($username, '', LDAP_ESCAPE_FILTER).'))';
        $result = @ldap_search($ldap, (string) $this->config->get('base_dn'), $filter, ['dn']);
        if ($result !== false) {
            $groups = ldap_get_entries($ldap, $result);
            for ($i = 0; $i < (int) ($groups['count'] ?? 0); $i++) {
                $found[] = strtolower((string) $groups[$i]['dn']);
            }
        }

        return array_values(array_intersect($wanted, array_unique($found)));
    }

    private function attribute(string $key): string
    {
        // Attribute names come from the admin, but are still limited to safe characters.
        return preg_replace('/[^A-Za-z0-9-]/', '', (string) $this->config->get($key)) ?: 'cn';
    }

    /**
     * @param  array<string|int, mixed>  $entry
     */
    private function first(array $entry, string $attribute): string
    {
        $values = $entry[strtolower($attribute)] ?? null;

        return is_array($values) && ($values['count'] ?? 0) > 0 ? trim((string) $values[0]) : '';
    }
}
