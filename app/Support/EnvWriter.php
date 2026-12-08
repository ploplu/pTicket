<?php

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

/**
 * Updates KEY=value pairs in a .env file, keeping the rest of the file intact.
 * Commented-out keys ("# KEY=") are replaced in place; unknown keys are appended.
 */
class EnvWriter
{
    public function __construct(private readonly string $path) {}

    /**
     * @param  array<string, string|int|bool|null>  $values
     */
    public function set(array $values): void
    {
        $contents = is_file($this->path) ? file_get_contents($this->path) : '';

        if ($contents === false) {
            throw new RuntimeException("Unable to read {$this->path}.");
        }

        foreach ($values as $key => $value) {
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key)) {
                throw new InvalidArgumentException("Invalid environment key [{$key}].");
            }

            $line = $key.'='.$this->format($value);
            $pattern = '/^#?\s*'.preg_quote($key, '/').'=.*$/m';

            $contents = preg_match($pattern, $contents)
                ? preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $line), $contents, 1)
                : rtrim($contents, "\r\n")."\n".$line."\n";
        }

        if (file_put_contents($this->path, $contents, LOCK_EX) === false) {
            throw new RuntimeException("Unable to write {$this->path}.");
        }
    }

    private function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        $value = (string) $value;

        if (preg_match('/[\r\n]/', $value)) {
            throw new InvalidArgumentException('Environment values may not contain line breaks.');
        }

        if ($value === '' || preg_match('/[\s#"\'\\\\$=]/', $value)) {
            return '"'.addcslashes($value, '"\\$').'"';
        }

        return $value;
    }
}
