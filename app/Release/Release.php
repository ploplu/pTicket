<?php

namespace App\Release;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * What belongs to a release, and the signing shared by the release builder
 * and the updater. Everything not listed here (.env, storage, the SQLite
 * database, tests, …) is never put into a package nor touched by an update.
 */
final class Release
{
    public const FORMAT = 1;

    /**
     * Top-level folders and files of a release. Never add an entry: installed
     * versions check package paths against their own copy of this list and
     * reject the whole package ("not an update package"). Put new files inside
     * an existing folder instead (e.g. resources/).
     */
    public const INCLUDE = [
        'app', 'bootstrap', 'config', 'database', 'docs', 'lang', 'public', 'resources', 'routes', 'setup', 'vendor',
        '.env.example', 'artisan', 'CHANGELOG.md', 'composer.json', 'composer.lock', 'README.md', 'release-key.pub', 'VERSION',
    ];

    /** Files a server may have edited for its own layout: updated in the project, never copied to a separate web root. */
    public const SITE_FILES = ['public/index.php', 'public/cron.php', 'public/.htaccess', 'public/web.config'];

    public static function root(): string
    {
        return rtrim((string) config('ticket.release.root', base_path()), '\\/');
    }

    /** The installed version, from the VERSION file. */
    public static function version(?string $root = null): string
    {
        $file = ($root ?? self::root()).'/VERSION';
        $version = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return self::validVersion($version) ? $version : '0.0.0';
    }

    public static function validVersion(string $version): bool
    {
        return preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/', $version) === 1;
    }

    /**
     * A relative path inside a release: forward slashes, no "..", one of the
     * INCLUDE entries and not excluded. Guards every path read from a package.
     */
    public static function safePath(string $path): bool
    {
        if ($path === '' || strlen($path) > 400 || preg_match('#[\\\\:\x00-\x1f]|^/|//|(^|/)\.\.?(/|$)#', $path)) {
            return false;
        }

        $first = explode('/', $path, 2)[0];

        return in_array($first, self::INCLUDE, true) && ! self::excluded($path);
    }

    public static function excluded(string $path): bool
    {
        foreach (explode('/', $path) as $segment) {
            if (in_array($segment, ['.git', '.svn', '.idea', '.vscode', 'node_modules', '.DS_Store', 'Thumbs.db'], true)) {
                return true;
            }
        }

        return preg_match('#^bootstrap/cache/[^/]+\.php$#', $path) === 1          // caches written on the server
            || preg_match('#^database/[^/]*\.(sqlite|db)#i', $path) === 1          // the database itself
            || preg_match('#^public/(storage|hot)(/|$)#', $path) === 1;
    }

    /**
     * Every release file under $root with its SHA-256, sorted by path.
     *
     * @return array<string, string>
     */
    public static function files(string $root): array
    {
        $files = [];

        foreach (self::INCLUDE as $entry) {
            $path = "{$root}/{$entry}";

            if (is_file($path)) {
                $files[$entry] = hash_file('sha256', $path);

                continue;
            }
            if (! is_dir($path)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->isLink()) {
                    continue;
                }
                $relative = $entry.'/'.str_replace('\\', '/', substr($file->getPathname(), strlen($path) + 1));
                if (self::safePath($relative)) {
                    $files[$relative] = hash_file('sha256', $file->getPathname());
                }
            }
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /** The lowest PHP version a composer.json allows ("^8.2" → "8.2"). */
    public static function phpRequirement(string $root): ?string
    {
        $composer = json_decode((string) @file_get_contents("{$root}/composer.json"), true);

        return preg_match('/(\d+\.\d+(\.\d+)?)/', (string) ($composer['require']['php'] ?? ''), $m) ? $m[1] : null;
    }

    public static function sign(string $message, string $secretKey): string
    {
        self::needSodium();

        return base64_encode(sodium_crypto_sign_detached($message, $secretKey));
    }

    public static function verify(string $message, string $signature, string $publicKey): bool
    {
        self::needSodium();
        $raw = base64_decode(trim($signature), true);

        return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_BYTES
            && strlen($publicKey) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
            && sodium_crypto_sign_verify_detached($raw, $message, $publicKey);
    }

    /** The public key of release-key.pub, or null when there is none. */
    public static function publicKey(): ?string
    {
        $file = (string) config('ticket.release.public_key');
        $key = is_file($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;

        return is_string($key) && strlen($key) === 32 ? $key : null;
    }

    public static function needSodium(): void
    {
        if (! function_exists('sodium_crypto_sign_detached')) {
            throw new RuntimeException('The PHP extension "sodium" is needed for signed update packages.');
        }
    }
}
