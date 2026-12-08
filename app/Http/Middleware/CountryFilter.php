<?php

namespace App\Http\Middleware;

use App\Support\GeoIp;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows or denies requests by the visitor's country. Applies to everyone,
 * admins included; addresses on the IP allow-list always pass.
 *
 * Settings: geo_mode = off | allow (only listed countries) | deny (all but listed),
 * geo_countries = ISO codes, geo_ip_allowlist = IPs/CIDR ranges that bypass the
 * filter, geo_allow_unknown = whether unresolvable IPs (private networks,
 * missing database) are let through.
 */
class CountryFilter
{
    public function __construct(
        private readonly Settings $settings,
        private readonly GeoIp $geoIp,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('up')) {
            abort_unless($this->allows((string) $request->ip()), 403, __('account.country_blocked'));
        }

        return $next($request);
    }

    /**
     * Whether an address passes, with the stored settings or with proposed
     * ones (the admin panel uses that to refuse changes that lock the admin out).
     *
     * @param  array{geo_mode?: string, geo_countries?: list<string>, geo_ip_allowlist?: list<string>, geo_allow_unknown?: bool}|null  $config
     */
    public function allows(string $ip, ?array $config = null): bool
    {
        $get = fn (string $key, mixed $default) => $config !== null && array_key_exists($key, $config)
            ? $config[$key]
            : $this->settings->get($key, $default);

        $mode = $get('geo_mode', 'off');

        if ($mode === 'off') {
            return true;
        }

        $allowlist = (array) $get('geo_ip_allowlist', []);

        if ($allowlist && IpUtils::checkIp($ip, $allowlist)) {
            return true;
        }

        $countries = array_map('strtoupper', (array) $get('geo_countries', []));
        $country = $this->geoIp->country($ip);

        return $country === null
            ? (bool) $get('geo_allow_unknown', true)
            : ($mode === 'allow') === in_array($country, $countries, true);
    }
}
