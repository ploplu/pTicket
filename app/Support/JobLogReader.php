<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Reads the daily jobs log files (see JobLog) for Administration → Jobs log.
 */
class JobLogReader
{
    /** Only the end of a very large file is read. */
    public const MAX_BYTES = 5 * 1024 * 1024;

    public const ERROR_LEVELS = ['ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    public const WARNING_LEVELS = ['WARNING', ...self::ERROR_LEVELS];

    /**
     * The daily files, newest first.
     *
     * @return array<string, array{path: string, size: int}> date (Y-m-d) => file
     */
    public function files(): array
    {
        $base = (string) config('logging.channels.jobs.path', storage_path('logs/jobs.log'));
        $name = pathinfo($base, PATHINFO_FILENAME);
        $files = [];

        foreach (glob(dirname($base).DIRECTORY_SEPARATOR.$name.'-*.log') ?: [] as $path) {
            if (preg_match('/-(\d{4}-\d{2}-\d{2})\.log$/', $path, $m)) {
                $files[$m[1]] = ['path' => $path, 'size' => (int) filesize($path)];
            }
        }

        krsort($files);

        return $files;
    }

    public function path(string $date): ?string
    {
        return $this->files()[$date]['path'] ?? null;
    }

    /**
     * The entries of one day, newest first.
     *
     * @return array{entries: list<array{time: ?Carbon, level: string, message: string, context: array<string, mixed>, more: string}>, truncated: bool}
     */
    public function read(string $date): array
    {
        $path = $this->path($date);

        if ($path === null) {
            return ['entries' => [], 'truncated' => false];
        }

        $size = (int) filesize($path);
        $truncated = $size > self::MAX_BYTES;
        $handle = fopen($path, 'rb');

        if ($truncated) {
            fseek($handle, -self::MAX_BYTES, SEEK_END);
            fgets($handle); // Skip the partial first line.
        }

        $entries = [];
        $current = null;

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");

            if (preg_match('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\] [\w-]+\.([A-Z]+): (.*)$/', $line, $m)) {
                if ($current) {
                    $entries[] = $current;
                }
                [$message, $context] = $this->split($m[3]);
                $current = [
                    'time' => $this->time($m[1]),
                    'level' => $m[2],
                    'message' => $message,
                    'context' => $context,
                    'more' => '',
                ];
            } elseif ($current && $line !== '') {
                // A stack trace or another continuation line.
                $current['more'] .= ($current['more'] === '' ? '' : "\n").$line;
            }
        }

        if ($current) {
            $entries[] = $current;
        }

        fclose($handle);

        return ['entries' => array_reverse($entries), 'truncated' => $truncated];
    }

    /**
     * Errors in the last 24 hours (today's and yesterday's file).
     */
    public function recentErrors(): int
    {
        $since = now()->subDay();
        $count = 0;

        foreach ([now()->format('Y-m-d'), now()->subDay()->format('Y-m-d')] as $date) {
            foreach ($this->read($date)['entries'] as $entry) {
                if (in_array($entry['level'], self::ERROR_LEVELS, true) && $entry['time']?->gte($since)) {
                    $count++;
                }
            }
        }

        return $count;
    }

    /** A context value as text: lists and objects as compact JSON. */
    public static function display(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'yes' : 'no',
            $value === null => '–',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
    }

    /**
     * "Mail sent. {"ticket":"…"}" => ["Mail sent.", ["ticket" => "…"]]
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function split(string $text): array
    {
        $text = preg_replace('/ \[\]$/', '', rtrim($text));
        $offset = 0;

        while (($pos = strpos($text, ' {', $offset)) !== false) {
            $decoded = json_decode(substr($text, $pos + 1), true);

            if (is_array($decoded)) {
                return [substr($text, 0, $pos), $decoded];
            }

            $offset = $pos + 1;
        }

        return [$text, []];
    }

    private function time(string $value): ?Carbon
    {
        try {
            return Carbon::parse($value, config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }
}
