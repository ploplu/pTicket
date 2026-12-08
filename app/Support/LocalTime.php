<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Timestamps are stored in the application timezone (UTC); people see them,
 * and "today"/"this week" are counted, in the display timezone: the
 * `timezone` setting, falling back to TICKET_TIMEZONE.
 */
class LocalTime
{
    public static function tz(): string
    {
        $tz = (string) (app(Settings::class)->get('timezone') ?: config('ticket.timezone', 'UTC'));

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'UTC';
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::tz());
    }

    /**
     * A copy of a stored timestamp in the display timezone.
     */
    public static function of(?CarbonInterface $time): ?CarbonImmutable
    {
        return $time ? CarbonImmutable::instance($time)->setTimezone(self::tz()) : null;
    }

    public static function format(?CarbonInterface $time, string $format = 'Y-m-d H:i'): string
    {
        return self::of($time)?->format($format) ?? '';
    }
}
