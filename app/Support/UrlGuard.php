<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Validates outbound URLs (webhooks) against SSRF: only http(s), and the host
 * must resolve exclusively to public addresses unless private targets are
 * explicitly allowed. Returns the address to pin the connection to, so a DNS
 * answer cannot change between the check and the request.
 */
class UrlGuard
{
    /**
     * @return array{host: string, port: int, ip: string}
     */
    public function resolve(string $url, bool $allowPrivate = false): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Only http(s) URLs without credentials are allowed.');
        }

        $host = trim($host, '[]');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->lookup($host);

        if ($ips === []) {
            throw new InvalidArgumentException("Host {$host} could not be resolved.");
        }

        if (! $allowPrivate) {
            foreach ($ips as $ip) {
                if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    throw new InvalidArgumentException("Host {$host} resolves to a private or reserved address.");
                }
            }
        }

        return ['host' => $host, 'port' => (int) $port, 'ip' => $ips[0]];
    }

    /**
     * @return list<string>
     */
    protected function lookup(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }
}
