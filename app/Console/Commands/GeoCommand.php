<?php

namespace App\Console\Commands;

use App\Support\Settings;
use Illuminate\Console\Command;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Manages country filtering from the server, e.g. to recover from a lock-out.
 */
class GeoCommand extends Command
{
    protected $signature = 'ticket:geo
        {action=show : show | mode | countries | allow-ip | remove-ip}
        {value? : off|allow|deny for "mode", comma-separated ISO codes for "countries", an IP or CIDR range for "allow-ip"/"remove-ip"}';

    protected $description = 'Show or change country filtering and the IP allow-list';

    public function handle(Settings $settings): int
    {
        $value = trim((string) $this->argument('value'));

        switch ($this->argument('action')) {
            case 'show':
                break;

            case 'mode':
                if (! in_array($value, ['off', 'allow', 'deny'], true)) {
                    return $this->reject('Mode must be off, allow or deny.');
                }
                $settings->set('geo_mode', $value);
                break;

            case 'countries':
                $codes = array_values(array_unique(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', $value)))));
                foreach ($codes as $code) {
                    if (! preg_match('/^[A-Z]{2}$/', $code)) {
                        return $this->reject("Invalid country code: {$code}");
                    }
                }
                $settings->set('geo_countries', $codes);
                break;

            case 'allow-ip':
                if (! self::isValidRange($value)) {
                    return $this->reject("Invalid IP address or CIDR range: {$value}");
                }
                $list = (array) $settings->get('geo_ip_allowlist', []);
                $settings->set('geo_ip_allowlist', array_values(array_unique([...$list, $value])));
                break;

            case 'remove-ip':
                $list = (array) $settings->get('geo_ip_allowlist', []);
                $settings->set('geo_ip_allowlist', array_values(array_diff($list, [$value])));
                break;

            default:
                return $this->reject('Unknown action. Use show, mode, countries, allow-ip or remove-ip.');
        }

        $this->components->twoColumnDetail('Mode', $settings->get('geo_mode', 'off'));
        $this->components->twoColumnDetail('Countries', implode(', ', (array) $settings->get('geo_countries', [])) ?: '-');
        $this->components->twoColumnDetail('IP allow-list', implode(', ', (array) $settings->get('geo_ip_allowlist', [])) ?: '-');
        $this->components->twoColumnDetail('Unknown locations', $settings->get('geo_allow_unknown', true) ? 'allowed' : 'blocked');

        return self::SUCCESS;
    }

    public static function isValidRange(string $value): bool
    {
        [$ip, $bits] = array_pad(explode('/', $value, 2), 2, null);

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        if ($bits === null) {
            return true;
        }

        $max = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 128 : 32;

        return ctype_digit($bits) && (int) $bits <= $max && IpUtils::checkIp($ip, $value);
    }

    private function reject(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
