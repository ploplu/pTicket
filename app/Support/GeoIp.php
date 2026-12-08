<?php

namespace App\Support;

use GeoIp2\Database\Reader;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves an IP address to an ISO 3166-1 alpha-2 country code using the
 * local MaxMind GeoLite2 database (see `php artisan ticket:geoip-update`).
 */
class GeoIp
{
    private ?Reader $reader = null;

    private bool $unavailable = false;

    public function country(string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null; // private, loopback or reserved addresses have no country
        }

        $reader = $this->reader();

        if (! $reader) {
            return null;
        }

        try {
            return $reader->country($ip)->country->isoCode;
        } catch (Throwable) {
            return null;
        }
    }

    public function available(): bool
    {
        return $this->reader() !== null;
    }

    private function reader(): ?Reader
    {
        if ($this->reader || $this->unavailable) {
            return $this->reader;
        }

        $path = config('ticket.geoip.database');

        try {
            return $this->reader = new Reader($path);
        } catch (Throwable $e) {
            $this->unavailable = true;
            Log::warning('GeoIP database unavailable; country filtering is not applied.', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
