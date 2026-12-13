<?php

namespace App\Release;

use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds signed update packages on the developer's PC.
 *
 * A package is a zip with release.json (version, the file list of the new
 * version with checksums, what to delete), release.sig (Ed25519 signature of
 * release.json) and the files under files/. A full package holds every file;
 * an update package (--from) only the files that changed since that version.
 */
class ReleaseBuilder
{
    public function __construct(private ?string $root = null) {}

    private function root(): string
    {
        return $this->root ?? Release::root();
    }

    public function output(): string
    {
        return rtrim((string) config('ticket.release.output'), '\\/');
    }

    public function manifestPath(string $version): string
    {
        return $this->output()."/manifests/{$version}.json";
    }

    /**
     * Creates the signing key pair: the private key outside the project, the public key as release-key.pub.
     *
     * @return array{private: string, public: string}
     */
    public function createKeys(bool $force = false): array
    {
        Release::needSodium();
        $private = (string) config('ticket.release.private_key');
        $public = (string) config('ticket.release.public_key');

        if (is_file($private) && ! $force) {
            throw new RuntimeException("A signing key already exists: {$private}. Keep it: installations only accept packages signed with it.");
        }

        $pair = sodium_crypto_sign_keypair();
        if (! is_dir(dirname($private)) && ! mkdir(dirname($private), 0700, true) && ! is_dir(dirname($private))) {
            throw new RuntimeException('Cannot create '.dirname($private).'.');
        }
        file_put_contents($private, base64_encode(sodium_crypto_sign_secretkey($pair))."\n");
        @chmod($private, 0600);
        file_put_contents($public, base64_encode(sodium_crypto_sign_publickey($pair))."\n");

        return ['private' => $private, 'public' => $public];
    }

    /**
     * @return array{path: string, version: string, from: ?string, files: int, deleted: int, size: int}
     */
    public function build(?string $from = null, bool $force = false): array
    {
        $root = $this->root();
        $version = Release::version($root);
        $secret = $this->secretKey();

        if ($version === '0.0.0') {
            throw new RuntimeException('The VERSION file is missing or not a version like 1.2.3.');
        }
        if (sodium_crypto_sign_publickey_from_secretkey($secret) !== Release::publicKey()) {
            throw new RuntimeException('release-key.pub does not belong to the signing key. Run ticket:release --keys once, or restore the right key.');
        }

        $files = Release::files($root);
        $known = $this->manifestPath($version);
        if (is_file($known) && ! $force && json_decode((string) file_get_contents($known), true)['files'] !== $files) {
            throw new RuntimeException("Version {$version} was already released with other files. Raise the number in VERSION (and add it to CHANGELOG.md).");
        }

        $included = array_keys($files);
        $deleted = [];

        if ($from !== null) {
            if (! Release::validVersion($from) || version_compare($from, $version, '>=')) {
                throw new RuntimeException("--from must be an older version than {$version}.");
            }
            if (! is_file($old = $this->manifestPath($from))) {
                throw new RuntimeException("No file list of version {$from} in ".dirname($old).'. Only versions built with ticket:release can be updated from.');
            }
            $previous = json_decode((string) file_get_contents($old), true, 512, JSON_THROW_ON_ERROR)['files'];
            // Changed files, plus Composer's autoloader files every time: they belong together
            // (vendor/autoload.php and autoload_real.php name the loader class, autoload_static.php
            // holds the class autoload_real.php loads), and an installation
            // built elsewhere can have other ones than the previous release. Half of a set stops
            // every request, the updater's own included. Kept in file order, so they are swapped
            // one right after the other.
            $included = array_keys(array_filter($files, fn (string $hash, string $path) => ($previous[$path] ?? null) !== $hash
                || $path === 'vendor/autoload.php' || str_starts_with($path, 'vendor/composer/'), ARRAY_FILTER_USE_BOTH));
            $deleted = array_values(array_diff(array_keys($previous), array_keys($files)));
        }

        $manifest = [
            'app' => 'ticket',
            'format' => Release::FORMAT,
            'version' => $version,
            'from' => $from,
            'created_at' => now()->toIso8601String(),
            'php' => Release::phpRequirement($root),
            'included' => $included,
            'deleted' => $deleted,
            'files' => $files,
        ];
        $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $name = $from === null ? "ticket-{$version}.zip" : "ticket-{$from}-to-{$version}.zip";
        $target = $this->output().'/'.$name;
        $partial = "{$target}.part";
        @mkdir(dirname($known), 0775, true);

        $zip = new ZipArchive;
        try {
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Cannot write {$partial}.");
            }
            $zip->addFromString('release.json', $json);
            $zip->addFromString('release.sig', Release::sign($json, $secret));
            foreach ($included as $path) {
                $zip->addFile("{$root}/{$path}", "files/{$path}");
            }
            if (! $zip->close()) {
                throw new RuntimeException('Writing the package failed: '.$zip->getStatusString());
            }
            @unlink($target);
            rename($partial, $target);
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($partial);
            throw $e;
        }

        // The file list of this version, so later packages can contain only what changed.
        file_put_contents($known, json_encode(['version' => $version, 'files' => $files], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return ['path' => $target, 'version' => $version, 'from' => $from, 'files' => count($included), 'deleted' => count($deleted), 'size' => (int) filesize($target)];
    }

    private function secretKey(): string
    {
        Release::needSodium();
        $file = (string) config('ticket.release.private_key');
        $key = is_file($file) ? base64_decode(trim((string) file_get_contents($file)), true) : false;

        if (! is_string($key) || strlen($key) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException("No signing key at {$file}. Create one with: php artisan ticket:release --keys");
        }

        return $key;
    }
}
