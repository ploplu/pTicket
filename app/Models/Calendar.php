<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Business hours and holidays. SLAs with a calendar only count the minutes
 * inside its opening hours, outside holidays.
 *
 * hours:    ISO weekday (1 = Monday … 7 = Sunday) => list of ["HH:MM", "HH:MM"] ranges
 * holidays: one per line, "YYYY-MM-DD name" (once), "MM-DD name" (every year)
 *           or "easter+N name" (N days after Easter Sunday, e.g. easter+1 = Easter Monday)
 */
class Calendar extends Model
{
    /** Never look further than this for business minutes (safety net for empty calendars). */
    private const MAX_DAYS = 3660;

    protected $fillable = ['name', 'timezone', 'hours', 'holidays'];

    protected $attributes = [
        'timezone' => 'Europe/Luxembourg',
        'holidays' => null,
    ];

    /** @var array<int, array<string, true>> year => holiday dates (Y-m-d) */
    private array $holidayCache = [];

    protected function casts(): array
    {
        return ['hours' => 'array'];
    }

    public function slas(): HasMany
    {
        return $this->hasMany(Sla::class);
    }

    /**
     * Business minutes between two moments (0 when $to is not after $from).
     */
    public function minutesBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        $from = CarbonImmutable::instance($from)->setTimezone($this->timezone);
        $to = CarbonImmutable::instance($to)->setTimezone($this->timezone);
        if ($to <= $from) {
            return 0;
        }

        $seconds = 0;
        for ($day = $from->startOfDay(), $i = 0; $day <= $to && $i < self::MAX_DAYS; $day = $day->addDay(), $i++) {
            foreach ($this->rangesOn($day) as [$start, $end]) {
                $overlap = min($end->getTimestamp(), $to->getTimestamp()) - max($start->getTimestamp(), $from->getTimestamp());
                $seconds += max(0, $overlap);
            }
        }

        return intdiv($seconds, 60);
    }

    /**
     * The moment when the given number of business minutes after $from have passed.
     */
    public function addMinutes(CarbonInterface $from, int $minutes): CarbonImmutable
    {
        $from = CarbonImmutable::instance($from)->setTimezone($this->timezone);
        $left = max(0, $minutes) * 60;

        for ($day = $from->startOfDay(), $i = 0; $i < self::MAX_DAYS; $day = $day->addDay(), $i++) {
            foreach ($this->rangesOn($day) as [$start, $end]) {
                $start = $start->max($from);
                if ($end <= $start) {
                    continue;
                }
                $available = $end->getTimestamp() - $start->getTimestamp();
                if ($left <= $available) {
                    return $start->addSeconds($left)->setTimezone(config('app.timezone'));
                }
                $left -= $available;
            }
        }

        return $from->addMinutes($minutes)->setTimezone(config('app.timezone')); // no opening hours at all
    }

    public function isHoliday(CarbonInterface $day): bool
    {
        $year = (int) $day->format('Y');
        $this->holidayCache[$year] ??= array_map(fn () => true, $this->holidaysIn($year));

        return isset($this->holidayCache[$year][$day->format('Y-m-d')]);
    }

    /**
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function rangesOn(CarbonImmutable $day): array
    {
        if ($this->isHoliday($day)) {
            return [];
        }

        $ranges = [];
        foreach ((array) ($this->hours[(string) $day->isoWeekday()] ?? []) as $range) {
            [$start, $end] = array_pad((array) $range, 2, null);
            if (! preg_match('/^\d{2}:\d{2}$/', (string) $start) || ! preg_match('/^\d{2}:\d{2}$/', (string) $end)) {
                continue;
            }
            $from = $day->setTimeFromTimeString($start);
            $to = $end === '24:00' ? $day->addDay() : $day->setTimeFromTimeString($end);
            if ($to > $from) {
                $ranges[] = [$from, $to];
            }
        }

        return $ranges;
    }

    /**
     * The holidays of a year, date (Y-m-d) => name, in date order. Unreadable lines are skipped
     * (the form refuses them; this keeps a broken calendar from breaking ticket pages).
     *
     * @return array<string, string>
     */
    public function holidaysIn(int $year): array
    {
        try {
            $holidays = self::parseHolidays((string) $this->holidays);
        } catch (\InvalidArgumentException) {
            return [];
        }

        $dates = [];
        $easter = CarbonImmutable::create($year, 3, 21)->addDays(self::easterDays($year));
        foreach ($holidays as $holiday) {
            $date = match ($holiday['kind']) {
                'once' => str_starts_with($holiday['value'], $year.'-') ? $holiday['value'] : null,
                'yearly' => $year.'-'.$holiday['value'],
                'easter' => $easter->addDays((int) $holiday['value'])->format('Y-m-d'),
            };
            if ($date) {
                $dates[$date] = $holiday['name'];
            }
        }
        ksort($dates);

        return $dates;
    }

    /**
     * @return list<array{kind: string, value: string, name: string, line: int}>
     *
     * @throws \InvalidArgumentException with the line number when a line cannot be read
     */
    public static function parseHolidays(string $text): array
    {
        $holidays = [];
        foreach (preg_split('/\R/', $text) as $i => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            [$when, $name] = array_pad(preg_split('/\s+/', $line, 2), 2, '');

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $when) && checkdate((int) substr($when, 5, 2), (int) substr($when, 8, 2), (int) substr($when, 0, 4))) {
                $holidays[] = ['kind' => 'once', 'value' => $when, 'name' => $name, 'line' => $i + 1];
            } elseif (preg_match('/^\d{2}-\d{2}$/', $when) && checkdate((int) substr($when, 0, 2), (int) substr($when, 3, 2), 2024)) {
                $holidays[] = ['kind' => 'yearly', 'value' => $when, 'name' => $name, 'line' => $i + 1];
            } elseif (preg_match('/^easter([+-]\d{1,3})?$/i', $when, $m)) {
                $holidays[] = ['kind' => 'easter', 'value' => (string) (int) ($m[1] ?? 0), 'name' => $name, 'line' => $i + 1];
            } else {
                throw new \InvalidArgumentException((string) ($i + 1));
            }
        }

        return $holidays;
    }

    /**
     * Days from 21 March to Easter Sunday (Gregorian calendar, anonymous algorithm),
     * so no calendar extension is needed.
     */
    public static function easterDays(int $year): int
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return (int) CarbonImmutable::create($year, 3, 21)->diffInDays(CarbonImmutable::create($year, $month, $day));
    }
}
