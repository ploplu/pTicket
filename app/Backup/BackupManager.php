<?php

namespace App\Backup;

use App\Support\LocalTime;
use App\Support\Settings;
use FilesystemIterator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Creates, lists, verifies and restores backups.
 *
 * A backup is a zip with:
 *   manifest.json          format, driver, migrations, row counts, SHA-256 of every entry
 *   database/schema.json   CREATE statements
 *   database/<table>.jsonl rows
 *   files/...              the private storage disk (attachments, logo)
 *   env.enc                .env encrypted with the backup passphrase (optional)
 *
 * Restore verifies everything first, takes a safety backup, switches on
 * maintenance mode and rolls back to the safety backup if anything fails.
 */
class BackupManager
{
    public const FORMAT = 1;

    public const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.zip$/';

    public function __construct(
        private readonly DatabaseSnapshot $database,
        private readonly EnvVault $vault,
    ) {}

    public function dir(): string
    {
        $dir = rtrim((string) config('ticket.backup.path'), '\\/');

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create the backup folder {$dir}.");
        }

        return $dir;
    }

    /**
     * Full path of a backup by file name; refuses anything that is not a plain name.
     */
    public function path(string $name): string
    {
        if (! preg_match(self::NAME_PATTERN, $name) || ! is_file($path = $this->dir().DIRECTORY_SEPARATOR.$name)) {
            throw new RuntimeException('Backup not found.');
        }

        return $path;
    }

    /**
     * @return list<array{name: string, size: int, created: int, manifest: ?array}>
     */
    public function list(): array
    {
        $backups = [];

        foreach (glob($this->dir().DIRECTORY_SEPARATOR.'*.zip') ?: [] as $path) {
            $name = basename($path);
            if (! preg_match(self::NAME_PATTERN, $name)) {
                continue;
            }

            try {
                $manifest = $this->manifest($path);
            } catch (Throwable) {
                $manifest = null;
            }

            $backups[] = ['name' => $name, 'size' => (int) filesize($path), 'created' => (int) filemtime($path), 'manifest' => $manifest];
        }

        usort($backups, fn ($a, $b) => $b['created'] <=> $a['created'] ?: strcmp($b['name'], $a['name']));

        return $backups;
    }

    /**
     * @return string path of the new backup
     */
    public function create(?string $passphrase = null, string $prefix = 'backup'): string
    {
        @set_time_limit(0);

        $dir = $this->dir();
        $name = $prefix.'-'.LocalTime::now()->format('Ymd-His');
        for ($i = 2; file_exists("{$dir}/{$name}.zip"); $i++) {
            $name = $prefix.'-'.LocalTime::now()->format('Ymd-His')."-{$i}";
        }

        $target = "{$dir}/{$name}.zip";
        $partial = "{$target}.part";
        $tmp = "{$dir}/.tmp-".Str::random(12);
        mkdir($tmp, 0700);

        $zip = new ZipArchive;

        try {
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException("Cannot write {$partial}.");
            }

            $checksums = [];
            $add = function (string $source, string $entry) use ($zip, &$checksums) {
                $checksums[$entry] = hash_file('sha256', $source);
                $zip->addFile($source, $entry);
                $zip->setCompressionName($entry, ZipArchive::CM_DEFLATE);
            };
            $addString = function (string $content, string $entry) use ($zip, &$checksums) {
                $checksums[$entry] = hash('sha256', $content);
                $zip->addFromString($entry, $content);
            };

            // Database
            file_put_contents("{$tmp}/schema.json", json_encode($this->database->schema(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
            $add("{$tmp}/schema.json", 'database/schema.json');
            mkdir("{$tmp}/data");
            $tables = $this->database->dumpData("{$tmp}/data");
            foreach (array_keys($tables) as $table) {
                $add("{$tmp}/data/{$table}.jsonl", "database/{$table}.jsonl");
            }

            // Stored files
            $files = 0;
            foreach ($this->storedFiles() as $relative => $absolute) {
                $add($absolute, 'files/'.$relative);
                $files++;
            }

            // .env, only ever encrypted
            $passphrase = $passphrase ?? config('ticket.backup.passphrase');
            $withEnv = filled($passphrase) && is_file($envPath = (string) config('ticket.env_path'));
            if ($withEnv) {
                $addString($this->vault->encrypt((string) file_get_contents($envPath), (string) $passphrase), 'env.enc');
            }

            $manifest = [
                'app' => 'ticket',
                'format' => self::FORMAT,
                'created_at' => now()->toIso8601String(),
                'app_name' => app(Settings::class)->get('app_name', config('app.name')),
                'driver' => $this->database->driver(),
                'migrations' => $this->database->tables() === [] ? [] : \Illuminate\Support\Facades\DB::table('migrations')->orderBy('id')->pluck('migration')->all(),
                'tables' => $tables,
                'files' => $files,
                'env' => $withEnv,
                'key_fingerprint' => self::keyFingerprint(),
                'checksums' => $checksums,
            ];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            if (! $zip->close()) {
                throw new RuntimeException('Writing the backup failed: '.$zip->getStatusString());
            }

            rename($partial, $target);
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($partial);
            throw $e;
        } finally {
            $this->deleteTree($tmp);
        }

        Log::info('Backup created.', ['file' => basename($target), 'size' => filesize($target)]);

        return $target;
    }

    /**
     * Deletes all but the newest $keep backups.
     *
     * @return list<string> deleted file names
     */
    public function prune(int $keep): array
    {
        $deleted = [];

        foreach (array_slice($this->list(), max(1, $keep)) as $backup) {
            if (@unlink($this->dir().DIRECTORY_SEPARATOR.$backup['name'])) {
                $deleted[] = $backup['name'];
            }
        }

        return $deleted;
    }

    /**
     * Reads the manifest without verifying the content.
     *
     * @return array<string, mixed>
     */
    public function manifest(string $path): array
    {
        $zip = $this->open($path);

        try {
            $json = $zip->getFromName('manifest.json');
            $manifest = $json === false ? null : json_decode($json, true);

            if (! is_array($manifest) || ($manifest['app'] ?? null) !== 'ticket' || ! is_array($manifest['checksums'] ?? null)) {
                throw new RuntimeException('This is not a backup of this ticket system.');
            }

            if ((int) ($manifest['format'] ?? 0) > self::FORMAT) {
                throw new RuntimeException('This backup was made by a newer version. Update the application first.');
            }

            return $manifest;
        } finally {
            $zip->close();
        }
    }

    /**
     * Checks entry names and every checksum.
     *
     * @return array<string, mixed> the manifest
     */
    public function verify(string $path): array
    {
        $manifest = $this->manifest($path);
        $checksums = $manifest['checksums'];
        $zip = $this->open($path);

        try {
            $seen = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);

                if ($entry === 'manifest.json' || str_ends_with($entry, '/')) {
                    continue;
                }

                if (! self::safeEntry($entry) || ! isset($checksums[$entry])) {
                    throw new RuntimeException("Unexpected entry in the backup: {$entry}");
                }

                $stream = $zip->getStream($entry);
                $hash = hash_init('sha256');
                hash_update_stream($hash, $stream);
                fclose($stream);

                if (! hash_equals($checksums[$entry], hash_final($hash))) {
                    throw new RuntimeException("The backup is damaged: {$entry} does not match its checksum.");
                }

                $seen[$entry] = true;
            }

            if ($missing = array_diff(array_keys($checksums), array_keys($seen))) {
                throw new RuntimeException('The backup is incomplete: '.implode(', ', array_slice($missing, 0, 3)));
            }
        } finally {
            $zip->close();
        }

        return $manifest;
    }

    /**
     * Everything that would stop a restore, without changing anything.
     *
     * @return array<string, mixed> the manifest
     */
    public function check(string $path, ?string $passphrase = null, bool $withEnv = false, bool $ignoreKey = false): array
    {
        $manifest = $this->verify($path);

        if (($manifest['driver'] ?? null) !== $this->database->driver()) {
            throw new RuntimeException("This backup is from a {$manifest['driver']} database; this system uses {$this->database->driver()}.");
        }

        $known = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []);
        if ($unknown = array_diff((array) ($manifest['migrations'] ?? []), $known)) {
            throw new RuntimeException('This backup is from a newer version of the application ('.reset($unknown).'). Update the application first.');
        }

        if ($withEnv) {
            if (empty($manifest['env'])) {
                throw new RuntimeException('This backup does not contain the .env file.');
            }
            if (blank($passphrase)) {
                throw new RuntimeException('The passphrase is needed to restore the .env file.');
            }
            $env = $this->decryptEnv($path, (string) $passphrase);
            if (! preg_match('/^APP_KEY=\S+/m', $env)) {
                throw new RuntimeException('The .env in this backup has no APP_KEY.');
            }
        } elseif (! $ignoreKey && ($manifest['key_fingerprint'] ?? null) !== self::keyFingerprint()) {
            throw new RuntimeException('This backup was made with a different APP_KEY, so stored passwords and MFA secrets could not be decrypted. Restore its .env too (needs the passphrase), or set the original APP_KEY first.');
        }

        return $manifest;
    }

    /**
     * Replaces database and stored files with the backup.
     *
     * @return array{manifest: array<string, mixed>, safety: ?string}
     */
    public function restore(string $path, ?string $passphrase = null, bool $withEnv = false, bool $ignoreKey = false, bool $safety = true): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        $manifest = $this->check($path, $passphrase, $withEnv, $ignoreKey);
        $env = $withEnv ? $this->decryptEnv($path, (string) $passphrase) : null;

        $tmp = $this->dir().'/.tmp-'.Str::random(12);
        mkdir($tmp, 0700);

        $maintenance = app()->maintenanceMode();
        $wasDown = $maintenance->active();
        $safetyPath = null;

        try {
            $this->extractDatabase($path, $tmp);
            $schema = json_decode((string) file_get_contents("{$tmp}/schema.json"), true, 512, JSON_THROW_ON_ERROR);

            $safetyPath = $safety ? $this->create(null, 'pre-restore') : null;

            if (! $wasDown) {
                $maintenance->activate(['time' => time(), 'retry' => 60, 'status' => 503, 'secret' => null, 'redirect' => null, 'refresh' => null, 'template' => null, 'except' => []]);
            }

            try {
                $this->database->restore($schema, fn (string $table) => is_file($f = "{$tmp}/data/{$table}.jsonl") ? $f : null);
                $this->restoreFiles($path);

                if ($env !== null) {
                    $this->writeEnv($env);
                }
            } catch (Throwable $e) {
                Log::error('Restore failed, rolling back.', ['backup' => basename($path), 'error' => $e->getMessage()]);

                if ($safetyPath) {
                    try {
                        $this->restore($safetyPath, null, false, true, false);
                    } catch (Throwable $rollback) {
                        throw new RuntimeException("Restore failed ({$e->getMessage()}) and so did the rollback ({$rollback->getMessage()}). Restore ".basename($safetyPath).' manually.', 0, $e);
                    }
                    throw new RuntimeException('Restore failed and was rolled back: '.$e->getMessage(), 0, $e);
                }

                throw $e;
            }

            $this->afterRestore($env !== null);
        } finally {
            $this->deleteTree($tmp);
            if (! $wasDown) {
                $maintenance->deactivate();
            }
        }

        Log::warning('Backup restored.', ['backup' => basename($path), 'env' => $env !== null, 'safety' => $safetyPath ? basename($safetyPath) : null]);

        return ['manifest' => $manifest, 'safety' => $safetyPath];
    }

    /**
     * Adds an uploaded file to the backup folder after checking it.
     */
    public function import(string $source, string $originalName): string
    {
        $this->verify($source);

        $base = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'upload';
        $name = 'uploaded-'.LocalTime::now()->format('Ymd-His').'-'.Str::limit($base, 40, '').'.zip';
        $target = $this->dir().DIRECTORY_SEPARATOR.$name;

        if (! copy($source, $target)) {
            throw new RuntimeException('Could not store the uploaded backup.');
        }

        return $name;
    }

    public static function keyFingerprint(): string
    {
        return substr(hash_hmac('sha256', 'ticket-backup-key-check', (string) config('app.key')), 0, 16);
    }

    /**
     * Zip entry names from a backup are only used below a fixed folder; refuse
     * anything that could climb out of it.
     */
    public static function safeEntry(string $entry): bool
    {
        return $entry !== ''
            && ! str_contains($entry, '\\')
            && ! str_contains($entry, ':')
            && ! str_starts_with($entry, '/')
            && ! in_array('..', explode('/', $entry), true)
            && ! preg_match('/[\x00-\x1f]/', $entry)
            && (str_starts_with($entry, 'files/') || str_starts_with($entry, 'database/') || $entry === 'env.enc');
    }

    /**
     * @return array<string, string> relative path => absolute path
     */
    private function storedFiles(): array
    {
        $root = $this->filesRoot();
        if (! is_dir($root)) {
            return [];
        }

        $skip = $this->protectedPaths();
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $this->isProtected($file->getPathname(), $skip)) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if ($relative === '.gitignore') {
                continue;
            }
            $files[$relative] = $file->getPathname();
        }

        ksort($files);

        return $files;
    }

    private function restoreFiles(string $path): void
    {
        $root = $this->filesRoot();
        $skip = $this->protectedPaths();

        if (is_dir($root)) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($iterator as $item) {
                $item->isDir()
                    ? (! $this->isProtected($item->getPathname(), $skip) && @rmdir($item->getPathname()))
                    : (! $this->isProtected($item->getPathname(), $skip) && basename($item->getPathname()) !== '.gitignore' && @unlink($item->getPathname()));
            }
        } else {
            mkdir($root, 0755, true);
        }

        $zip = $this->open($path);

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if (! str_starts_with($entry, 'files/') || str_ends_with($entry, '/') || ! self::safeEntry($entry)) {
                    continue;
                }

                $target = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, substr($entry, 6));
                if ($this->isProtected($target, $skip)) {
                    continue;
                }
                if (! is_dir(dirname($target))) {
                    mkdir(dirname($target), 0755, true);
                }

                $in = $zip->getStream($entry);
                $out = fopen($target, 'wb');
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
        } finally {
            $zip->close();
        }
    }

    private function extractDatabase(string $path, string $tmp): void
    {
        mkdir("{$tmp}/data");
        $zip = $this->open($path);

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = (string) $zip->getNameIndex($i);
                if ($entry === 'database/schema.json') {
                    $target = "{$tmp}/schema.json";
                } elseif (preg_match('#^database/([A-Za-z0-9_]+)\.jsonl$#', $entry, $m)) {
                    $target = "{$tmp}/data/{$m[1]}.jsonl";
                } else {
                    continue;
                }

                $in = $zip->getStream($entry);
                $out = fopen($target, 'wb');
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
        } finally {
            $zip->close();
        }

        if (! is_file("{$tmp}/schema.json")) {
            throw new RuntimeException('The backup has no database schema.');
        }
    }

    private function decryptEnv(string $path, string $passphrase): string
    {
        $zip = $this->open($path);
        $blob = $zip->getFromName('env.enc');
        $zip->close();

        if ($blob === false) {
            throw new RuntimeException('This backup does not contain the .env file.');
        }

        return $this->vault->decrypt($blob, $passphrase);
    }

    private function writeEnv(string $content): void
    {
        $path = (string) config('ticket.env_path');

        if (is_file($path)) {
            copy($path, $path.'.before-restore');
        }

        file_put_contents($path.'.tmp', $content);
        rename($path.'.tmp', $path);
    }

    /**
     * Bring an older backup up to the current schema and drop everything cached
     * or signed in: sessions would otherwise point at restored user ids.
     */
    private function afterRestore(bool $envReplaced): void
    {
        Artisan::call('migrate', ['--force' => true]);

        Cache::flush();
        app(Settings::class)->flush();

        if (config('session.driver') === 'file') {
            foreach (glob(config('session.files').'/*') ?: [] as $file) {
                if (basename($file) !== '.gitignore') {
                    @unlink($file);
                }
            }
        }

        if ($envReplaced && is_file(app()->getCachedConfigPath())) {
            Artisan::call('config:clear');
        }
    }

    private function filesRoot(): string
    {
        return rtrim(Storage::disk('local')->path(''), '\\/');
    }

    /**
     * Never back up or delete the backups themselves or a live SQLite database.
     *
     * @return list<string>
     */
    private function protectedPaths(): array
    {
        $paths = [$this->dir()];

        if (config('database.default') === 'sqlite' || $this->database->driver() === 'sqlite') {
            $db = (string) config('database.connections.sqlite.database');
            foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                $paths[] = $db.$suffix;
            }
        }

        return array_values(array_filter(array_map(fn ($p) => self::normalise($p), $paths)));
    }

    /**
     * @param  list<string>  $protected
     */
    private function isProtected(string $path, array $protected): bool
    {
        $path = self::normalise($path);

        foreach ($protected as $p) {
            if ($path === $p || str_starts_with($path, $p.'/')) {
                return true;
            }
        }

        return false;
    }

    private static function normalise(string $path): string
    {
        $real = realpath($path);

        return strtolower(rtrim(str_replace('\\', '/', $real !== false ? $real : $path), '/'));
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('The file is not a readable zip archive.');
        }

        return $zip;
    }

    private function deleteTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
