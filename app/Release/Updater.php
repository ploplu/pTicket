<?php

namespace App\Release;

use App\Backup\BackupManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Installs update packages built by ticket:release, in short steps so no
 * request runs into the host's PHP time limit:
 *
 *   backup → extract (and verify) → maintenance on → replace files → migrate → finish
 *
 * Replaced and deleted files are moved aside and every change is journaled,
 * so a failure (or an interrupted step) can be rolled back: files from the
 * journal, the database from the backup taken first.
 */
class Updater
{
    public const STEPS = ['backup', 'extract', 'down', 'apply', 'migrate', 'finish'];

    public const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.zip$/';

    public function __construct(private readonly BackupManager $backups) {}

    public function dir(): string
    {
        $dir = rtrim((string) config('ticket.release.updates'), '\\/');

        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create the update folder {$dir}.");
        }

        return $dir;
    }

    public function packagePath(string $name): string
    {
        if (! preg_match(self::NAME_PATTERN, $name) || ! is_file($path = $this->dir().'/'.$name)) {
            throw new RuntimeException(__('admin.updates.not_found'));
        }

        return $path;
    }

    /**
     * Packages in the update folder (uploaded, or copied there by FTP).
     *
     * @return list<array{name: string, size: int, version: ?string, from: ?string}>
     */
    public function packages(): array
    {
        $list = [];

        foreach (glob($this->dir().'/*.zip') ?: [] as $path) {
            if (! preg_match(self::NAME_PATTERN, $name = basename($path))) {
                continue;
            }
            try {
                [$manifest] = $this->read($path, false);
            } catch (Throwable) {
                $manifest = [];
            }
            $list[] = ['name' => $name, 'size' => (int) filesize($path), 'version' => $manifest['version'] ?? null, 'from' => $manifest['from'] ?? null];
        }

        usort($list, fn ($a, $b) => version_compare((string) $b['version'], (string) $a['version']) ?: strcmp($a['name'], $b['name']));

        return $list;
    }

    /** Moves an uploaded package into the update folder after a first check. */
    public function import(string $source, string $originalName): string
    {
        [$manifest] = $this->read($source);
        $name = 'ticket-'.($manifest['from'] ? $manifest['from'].'-to-' : '').$manifest['version'].'.zip';
        @unlink($target = $this->dir().'/'.$name);

        if (! @rename($source, $target) && ! @copy($source, $target)) {
            throw new RuntimeException("Cannot store {$name}.");
        }

        return $name;
    }

    public function delete(string $name): void
    {
        $state = $this->state();
        if (($state['package'] ?? null) === $name && in_array($state['status'] ?? null, ['ready', 'running'], true)) {
            throw new RuntimeException(__('admin.updates.in_use'));
        }

        @unlink($this->packagePath($name));
    }

    /**
     * Checks a package and makes it the next update. Problems (wrong signature,
     * wrong version, PHP too old, files not writable) block the installation.
     *
     * @return array<string, mixed> the new state
     */
    public function prepare(string $name): array
    {
        $this->guardIdle();
        $path = $this->packagePath($name);
        $problems = [];

        try {
            [$manifest] = $this->read($path);
        } catch (Throwable $e) {
            return $this->save(['status' => 'invalid', 'package' => $name, 'problems' => [$e->getMessage()]]);
        }

        $installed = Release::version();
        $root = Release::root();

        if (version_compare($manifest['version'], $installed, '<=')) {
            $problems[] = __('admin.updates.problem_not_newer', ['version' => $manifest['version'], 'installed' => $installed]);
        }
        if ($manifest['from'] !== null && $manifest['from'] !== $installed) {
            $problems[] = __('admin.updates.problem_from', ['from' => $manifest['from'], 'installed' => $installed]);
        }
        if ($manifest['php'] && version_compare(PHP_VERSION, $manifest['php'], '<')) {
            $problems[] = __('admin.updates.problem_php', ['needed' => $manifest['php'], 'php' => PHP_VERSION]);
        }

        $unwritable = [];
        foreach ([...$manifest['included'], ...$this->deletions($manifest)] as $file) {
            if (! $this->writable("{$root}/{$file}")) {
                $unwritable[] = $file;
            }
        }
        if ($unwritable) {
            $problems[] = __('admin.updates.problem_writable', ['count' => count($unwritable), 'files' => implode(', ', array_slice($unwritable, 0, 5))]);
        }

        return $this->save([
            'status' => $problems ? 'invalid' : 'ready',
            'package' => $name,
            'problems' => $problems,
            'deletions' => $deletions = $this->deletions($manifest),
            'info' => [
                'version' => $manifest['version'],
                'from' => $manifest['from'],
                'installed' => $installed,
                'created_at' => $manifest['created_at'] ?? null,
                'files' => count($manifest['included']),
                'deleted' => count($deletions),
                'size' => (int) filesize($path),
                'modified' => $this->modifiedHere($manifest),
            ],
        ]);
    }

    /** Starts the prepared update. */
    public function start(?string $by = null): array
    {
        $state = $this->state();
        if (($state['status'] ?? null) !== 'ready') {
            throw new RuntimeException(__('admin.updates.not_ready'));
        }

        $state = $this->prepare($state['package']);
        if ($state['status'] !== 'ready') {
            throw new RuntimeException(implode(' ', $state['problems']));
        }

        $this->cleanWorkFolders();

        return $this->save($state + [
            'next' => 'backup',
            'cursor' => 0,
            'by' => $by,
            'started_at' => now()->toIso8601String(),
            'log' => [],
        ], ['status' => 'running']);
    }

    /**
     * Runs the next step (or the next part of it).
     *
     * @return array<string, mixed> the new state
     */
    public function run(): array
    {
        return $this->locked(function () {
            $state = $this->state();
            if (($state['status'] ?? null) !== 'running') {
                throw new RuntimeException(__('admin.updates.not_running'));
            }

            $step = $state['next'];
            @set_time_limit(max(60, (int) config('ticket.release.step_seconds') * 4));
            ignore_user_abort(true);

            try {
                [$manifest] = $this->read($this->packagePath($state['package']));
                $finished = $this->{'step'.ucfirst($step)}($state, $manifest);
            } catch (Throwable $e) {
                return $this->fail($state, $step, $e);
            }

            if ($finished) {
                $state['log'][] = ['step' => $step, 'at' => now()->toIso8601String()];
                $state['cursor'] = 0;
                $next = self::STEPS[array_search($step, self::STEPS, true) + 1] ?? null;
                $state['next'] = $next;

                if ($next === null) {
                    $state['status'] = 'done';
                    $state['finished_at'] = now()->toIso8601String();
                    Log::channel('admin')->info('Update installed.', ['from' => $state['info']['installed'], 'to' => $state['info']['version']]);
                }
            }

            return $this->save($state);
        });
    }

    /** Runs every step at once (command line). */
    public function runAll(?callable $progress = null): array
    {
        do {
            $state = $this->run();
            if ($progress && $state['status'] === 'running') {
                $progress($state['next']);
            }
        } while ($state['status'] === 'running');

        return $state;
    }

    /** Undoes an update that was interrupted (the browser closed, the PHP time limit hit). */
    public function rollback(): array
    {
        return $this->locked(function () {
            $state = $this->state();
            if (($state['status'] ?? null) !== 'running') {
                throw new RuntimeException(__('admin.updates.not_running'));
            }

            return $this->fail($state, $state['next'], new RuntimeException(__('admin.updates.rolled_back_by_hand')));
        });
    }

    /** Forgets a finished, failed or prepared update. */
    public function dismiss(): void
    {
        if (($this->state()['status'] ?? null) === 'running') {
            throw new RuntimeException(__('admin.updates.in_use'));
        }
        @unlink($this->dir().'/state.json');
    }

    /** @return array<string, mixed> */
    public function state(): array
    {
        $file = $this->dir().'/state.json';

        return is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    }

    // ---------------------------------------------------------------- steps

    protected function stepBackup(array &$state): bool
    {
        $state['migrations'] = $this->migrationCount();
        $state['backup'] = $this->backups->create(null, 'pre-update');

        return true;
    }

    /** Extracts the files into the staging folder and checks each against the signed checksums. */
    protected function stepExtract(array &$state, array $manifest): bool
    {
        $deadline = microtime(true) + (int) config('ticket.release.step_seconds');
        $staging = $this->dir().'/staging';
        $zip = $this->open($this->packagePath($state['package']));

        try {
            $included = $manifest['included'];
            for ($i = $state['cursor']; $i < count($included); $i++) {
                $file = $included[$i];
                $target = "{$staging}/{$file}";
                $this->ensureDir(dirname($target));

                $stream = $zip->getStream("files/{$file}");
                $out = $stream ? fopen($target, 'wb') : false;
                if (! $stream || ! $out || stream_copy_to_stream($stream, $out) === false) {
                    throw new RuntimeException("Cannot extract {$file}.");
                }
                fclose($stream);
                fclose($out);

                if (hash_file('sha256', $target) !== $manifest['files'][$file]) {
                    throw new RuntimeException(__('admin.updates.checksum', ['file' => $file]));
                }

                if (microtime(true) > $deadline && $i + 1 < count($included)) {
                    $state['cursor'] = $i + 1;
                    $state['progress'] = (int) floor(($i + 1) * 100 / count($included));

                    return false;
                }
            }
        } finally {
            $zip->close();
        }

        unset($state['progress']);

        return true;
    }

    protected function stepDown(array &$state): bool
    {
        $state['secret'] = Str::random(40);
        Artisan::call('down', ['--secret' => $state['secret'], '--retry' => 60]);

        return true;
    }

    /**
     * Replaces the files. Plain renames only, so it is quick and needs as
     * little of the (changing) code as possible. Resumable: files already in
     * the journal are skipped.
     */
    protected function stepApply(array &$state, array $manifest): bool
    {
        $root = Release::root();
        $staging = $this->dir().'/staging';
        $aside = $this->dir().'/rollback';
        $journal = $this->dir().'/journal.log';
        $done = $this->journal();
        $log = fopen($journal, 'ab');

        try {
            foreach ($manifest['included'] as $file) {
                if (isset($done[$file])) {
                    continue;
                }
                $target = "{$root}/{$file}";
                $existed = is_file($target);
                if ($existed) {
                    $this->move($target, "{$aside}/{$file}");
                }
                fwrite($log, json_encode(['op' => $existed ? 'replaced' : 'added', 'path' => $file])."\n");
                fflush($log);
                $this->move("{$staging}/{$file}", $target);
            }

            foreach ($state['deletions'] as $file) {
                if (! isset($done[$file]) && is_file($target = "{$root}/{$file}")) {
                    $this->move($target, "{$aside}/{$file}");
                    fwrite($log, json_encode(['op' => 'deleted', 'path' => $file])."\n");
                    fflush($log);
                }
            }
        } finally {
            fclose($log);
        }

        $this->clearCaches();

        return true;
    }

    protected function stepMigrate(array &$state): bool
    {
        Artisan::call('migrate', ['--force' => true]);
        $state['migrate_output'] = Str::limit(trim(Artisan::output()), 2000);

        return true;
    }

    protected function stepFinish(array &$state, array $manifest): bool
    {
        $root = Release::root();

        // Installations whose web root is a separate folder (public_html) get the new assets there too.
        $public = realpath(public_path());
        if ($public && $public !== realpath(base_path('public'))) {
            foreach ($manifest['included'] as $file) {
                if (str_starts_with($file, 'public/') && ! in_array($file, Release::SITE_FILES, true)) {
                    $target = $public.'/'.substr($file, 7);
                    $this->ensureDir(dirname($target));
                    copy("{$root}/{$file}", $target);
                }
            }
        }

        file_put_contents($this->dir().'/installed.json', json_encode(['version' => $manifest['version'], 'files' => $manifest['files']], JSON_UNESCAPED_SLASHES));
        $this->cleanWorkFolders();
        Artisan::call('up');
        @unlink($this->packagePath($state['package']));
        unset($state['secret']);

        return true;
    }

    // ------------------------------------------------------------- failure

    /** Puts everything back the way it was before the update, then reports the error. */
    private function fail(array $state, ?string $step, Throwable $error): array
    {
        Log::channel('admin')->error('Update failed.', ['step' => $step, 'error' => $error->getMessage()]);
        $state['status'] = 'failed';
        $state['failed_step'] = $step;
        $state['error'] = $error->getMessage();
        $state['rolled_back'] = false;

        try {
            if (is_file($this->dir().'/journal.log')) {
                $this->rollbackFiles();
                $state['rolled_back'] = true;
            }

            if (isset($state['backup'], $state['migrations']) && $this->migrationCount() !== $state['migrations']) {
                $this->backups->restore($state['backup'], null, false, true, false);
                $state['database_restored'] = true;
            }

            $this->cleanWorkFolders();
            if (isset($state['secret'])) {
                Artisan::call('up');
                unset($state['secret']);
            }
        } catch (Throwable $rollback) {
            Log::channel('admin')->critical('Update rollback failed.', ['error' => $rollback->getMessage()]);
            $state['rollback_error'] = $rollback->getMessage();
        }

        return $this->save($state);
    }

    private function rollbackFiles(): void
    {
        $root = Release::root();
        $aside = $this->dir().'/rollback';

        foreach (array_reverse($this->journal(true)) as $entry) {
            $target = "{$root}/{$entry['path']}";
            if ($entry['op'] === 'added') {
                @unlink($target);
            } elseif (is_file($saved = "{$aside}/{$entry['path']}")) {
                @unlink($target);
                $this->move($saved, $target);
            }
        }

        @unlink($this->dir().'/journal.log');
        $this->clearCaches();
    }

    // -------------------------------------------------------------- helpers

    /**
     * Reads and (by default) verifies a package.
     *
     * @return array{0: array<string, mixed>}
     */
    private function read(string $path, bool $verify = true): array
    {
        $zip = $this->open($path);
        $json = $zip->getFromName('release.json');
        $signature = $zip->getFromName('release.sig');
        $zip->close();

        if ($json === false || $signature === false) {
            throw new RuntimeException(__('admin.updates.not_a_package'));
        }

        if ($verify) {
            $key = Release::publicKey() ?? throw new RuntimeException(__('admin.updates.no_key'));
            if (! Release::verify($json, $signature, $key)) {
                throw new RuntimeException(__('admin.updates.bad_signature'));
            }
        }

        $manifest = json_decode($json, true);
        if (! is_array($manifest) || ! array_is_list($manifest['included'] ?? null) || ! array_is_list($manifest['deleted'] ?? null) || ! is_array($manifest['files'] ?? null)) {
            throw new RuntimeException(__('admin.updates.not_a_package'));
        }
        $paths = [...$manifest['included'], ...$manifest['deleted'], ...array_keys($manifest['files'])];

        if (($manifest['app'] ?? null) !== 'ticket' || ($manifest['format'] ?? null) !== Release::FORMAT
            || ! Release::validVersion((string) ($manifest['version'] ?? ''))
            || (($manifest['from'] ?? null) !== null && ! Release::validVersion((string) $manifest['from']))
            || array_filter($paths, fn ($p) => ! is_string($p) || ! Release::safePath($p))
            || array_diff($manifest['included'], array_keys($manifest['files']))) {
            throw new RuntimeException(__('admin.updates.not_a_package'));
        }

        $manifest += ['from' => null, 'php' => null];

        return [$manifest];
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException(__('admin.updates.not_a_package'));
        }

        return $zip;
    }

    /**
     * Files to delete: those the package lists, plus (with the file list of the
     * installed version) files the new version no longer has.
     *
     * @return list<string>
     */
    private function deletions(array $manifest): array
    {
        $deleted = $manifest['deleted'];
        $installed = $this->installedManifest();

        if ($manifest['from'] === null && $installed) {
            $deleted = array_diff(array_keys($installed['files']), array_keys($manifest['files']));
        }

        return array_values(array_filter($deleted, fn ($file) => Release::safePath($file) && ! isset($manifest['files'][$file])));
    }

    /**
     * Files the update replaces that were changed on this server since the last update (known only after one).
     *
     * @return list<string>
     */
    private function modifiedHere(array $manifest): array
    {
        $installed = $this->installedManifest();
        if (! $installed) {
            return [];
        }

        $root = Release::root();
        $modified = [];
        foreach ($manifest['included'] as $file) {
            if (isset($installed['files'][$file]) && is_file($path = "{$root}/{$file}")) {
                $hash = hash_file('sha256', $path);
                if ($hash !== $installed['files'][$file] && $hash !== $manifest['files'][$file]) {
                    $modified[] = $file;
                }
            }
        }

        return $modified;
    }

    private function installedManifest(): ?array
    {
        $file = $this->dir().'/installed.json';
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) && ($data['version'] ?? null) === Release::version() && is_array($data['files'] ?? null) ? $data : null;
    }

    /** @return array<string, true>|list<array{op: string, path: string}> */
    private function journal(bool $entries = false): array
    {
        $file = $this->dir().'/journal.log';
        $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $list = array_values(array_filter(array_map(fn ($l) => json_decode($l, true), $lines),
            fn ($e) => is_array($e) && in_array($e['op'] ?? null, ['added', 'replaced', 'deleted'], true) && Release::safePath((string) ($e['path'] ?? ''))));

        return $entries ? $list : array_fill_keys(array_column($list, 'path'), true);
    }

    private function writable(string $path): bool
    {
        if (file_exists($path)) {
            return is_writable($path) && is_writable(dirname($path));
        }
        while (! file_exists($path) && dirname($path) !== $path) {
            $path = dirname($path);
        }

        return is_dir($path) && is_writable($path);
    }

    private function move(string $from, string $to): void
    {
        $this->ensureDir(dirname($to));
        if (! @rename($from, $to) && ! (@copy($from, $to) && @unlink($from))) {
            throw new RuntimeException("Cannot move {$from} to {$to}.");
        }
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create {$dir}.");
        }
    }

    /** Cached configuration, routes and package lists are rebuilt from the new code. */
    private function clearCaches(): void
    {
        foreach (glob(Release::root().'/bootstrap/cache/*.php') ?: [] as $file) {
            @unlink($file);
        }
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    private function cleanWorkFolders(): void
    {
        foreach (['staging', 'rollback'] as $folder) {
            $this->deleteTree($this->dir().'/'.$folder);
        }
        @unlink($this->dir().'/journal.log');
    }

    private function deleteTree(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function migrationCount(): int
    {
        return DB::table('migrations')->count();
    }

    private function guardIdle(): void
    {
        if (($this->state()['status'] ?? null) === 'running') {
            throw new RuntimeException(__('admin.updates.in_use'));
        }
    }

    private function locked(callable $callback): array
    {
        $handle = fopen($this->dir().'/update.lock', 'c');
        if (! $handle || ! flock($handle, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException(__('admin.updates.busy'));
        }

        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return array<string, mixed> */
    private function save(array $state, array $override = []): array
    {
        $state = array_merge($state, $override);
        $file = $this->dir().'/state.json';
        file_put_contents("{$file}.tmp", json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        rename("{$file}.tmp", $file);

        return $state;
    }
}
