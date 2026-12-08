<?php

namespace App\Console\Commands;

use App\Backup\BackupManager;
use App\Release\GitHubUpdates;
use App\Release\Release;
use App\Release\Updater;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

class UpdateCommand extends Command
{
    /** Exit code of --check when a newer version is available. */
    public const UPDATE_AVAILABLE = 10;

    protected $signature = 'ticket:update
        {package? : Path of an update package (ticket-….zip); without it, the newest release is downloaded from GitHub}
        {--check : Only look for a newer release on GitHub (exit code 10 = one is available)}
        {--rollback : Undo an update that was interrupted}
        {--no-backup : Git checkouts: skip the backup taken before git pull}
        {--yes : Do not ask for confirmation}';

    protected $description = 'Install an update: a package file, the newest GitHub release, or git pull in a git checkout';

    public function handle(Updater $updater, GitHubUpdates $github): int
    {
        try {
            if ($this->option('rollback')) {
                return $this->report($updater->rollback());
            }
            if ($this->option('check')) {
                return $this->check($github);
            }

            $package = (string) $this->argument('package');
            if ($package !== '') {
                if (! is_file($package)) {
                    $this->error('Give the path of an update package.');

                    return self::FAILURE;
                }
                $copy = $updater->dir().'/upload-'.bin2hex(random_bytes(4)).'.zip';
                copy($package, $copy);
                $state = $updater->prepare($updater->import($copy, basename($package)));
            } elseif (GitHubUpdates::isGitCheckout()) {
                return $this->gitPull();
            } else {
                $this->line("Asking GitHub ({$github->repo()}) for the newest release...");
                $check = $github->check();
                if (isset($check['error'])) {
                    throw new RuntimeException($check['error']);
                }
                if (! $check['newer']) {
                    $this->info("Version {$check['installed']} is up to date (newest release: {$check['version']}).");

                    return self::SUCCESS;
                }
                $this->line(sprintf('Downloading %s (%.1f MB)...', $check['package']['name'] ?? '?', ($check['package']['size'] ?? 0) / 1048576));
                $state = $github->download();
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($state['status'] !== 'ready') {
            foreach ($state['problems'] as $problem) {
                $this->error($problem);
            }

            return self::FAILURE;
        }

        $info = $state['info'];
        $this->line("Update {$info['installed']} → {$info['version']}: {$info['files']} files, {$info['deleted']} to delete.");
        foreach ($info['modified'] as $file) {
            $this->warn("Changed on this server, will be replaced: {$file}");
        }
        if (! $this->option('yes') && ! $this->confirm('A backup is taken first. Install now?', true)) {
            return self::FAILURE;
        }

        $updater->start('console');

        return $this->report($updater->runAll(fn (string $next) => $this->line("  … {$next}")));
    }

    private function report(array $state): int
    {
        if ($state['status'] === 'done') {
            $this->info("Updated to {$state['info']['version']}.");

            return self::SUCCESS;
        }

        $this->error("Update failed: {$state['error']}");
        $this->line(($state['rolled_back'] ?? false) ? 'The files were put back.' : 'No files had been replaced.');
        if ($state['database_restored'] ?? false) {
            $this->line('The database was restored from the backup taken first.');
        }
        if (isset($state['rollback_error'])) {
            $this->error("Rolling back failed too: {$state['rollback_error']}. Restore the backup {$state['backup']} by hand.");
        }

        return self::FAILURE;
    }

    private function check(GitHubUpdates $github): int
    {
        $check = $github->check();
        if (isset($check['error'])) {
            $this->error($check['error']);

            return self::FAILURE;
        }

        if (! $check['newer']) {
            $this->info("Version {$check['installed']} is up to date (newest release: {$check['version']}).");

            return self::SUCCESS;
        }

        $this->info("Version {$check['version']} is available (installed: {$check['installed']}).");
        $this->line($check['url']);
        if (trim((string) $check['notes']) !== '') {
            $this->newLine();
            $this->line(trim((string) $check['notes']));
        }
        $this->newLine();
        $this->line(match (true) {
            GitHubUpdates::isGitCheckout() => 'Install it with: php artisan ticket:update (git pull)',
            $check['package'] !== null => 'Install it with: php artisan ticket:update, or under Administration → Updates.',
            default => 'The release has no update package yet.',
        });

        return self::UPDATE_AVAILABLE;
    }

    /**
     * A git checkout: git pull --ff-only, then composer install when
     * composer.lock changed, then the migrations, in fresh PHP processes so
     * the new code runs them.
     */
    private function gitPull(): int
    {
        $root = Release::root();
        $before = Release::version();
        $head = $this->exec(['git', 'rev-parse', 'HEAD'], $root);
        $lock = (string) @hash_file('sha256', "{$root}/composer.lock");

        if ($this->exec(['git', 'status', '--porcelain', '--untracked-files=no'], $root) !== '') {
            $this->warn('The checkout has local changes; git pull keeps them only if they do not touch the same files.');
        }

        if (! $this->option('no-backup')) {
            $this->line('Backup...');
            $this->line('  '.basename((string) app(BackupManager::class)->create(null, 'pre-update')));
        }

        $this->line('git pull --ff-only...');
        $this->line($this->exec(['git', 'pull', '--ff-only'], $root));

        if ($this->exec(['git', 'rev-parse', 'HEAD'], $root) === $head) {
            $this->info("Already up to date ({$before}).");

            return self::SUCCESS;
        }

        $this->exec([PHP_BINARY, 'artisan', 'down', '--retry=60'], $root);
        try {
            if ((string) @hash_file('sha256', "{$root}/composer.lock") !== $lock) {
                $this->line('composer install...');
                $composer = preg_split('/\s+/', trim((string) config('ticket.release.composer'))) ?: ['composer'];
                $args = ['install', '--no-interaction', '--no-progress', '--optimize-autoloader'];
                if (! is_dir("{$root}/vendor/phpunit")) {
                    $args[] = '--no-dev';           // installed without development packages: keep it so
                }
                $this->exec([...$composer, ...$args], $root);
            }

            foreach (glob("{$root}/bootstrap/cache/*.php") ?: [] as $file) {
                if (! in_array(basename($file), ['packages.php', 'services.php'], true)) {
                    @unlink($file);
                }
            }

            $this->line('Migrations...');
            $this->line($this->exec([PHP_BINARY, 'artisan', 'migrate', '--force'], $root));
        } finally {
            $this->exec([PHP_BINARY, 'artisan', 'up'], $root);
        }

        $this->info("Updated from {$before} to ".Release::version().'.');

        return self::SUCCESS;
    }

    /** @param list<string> $command */
    private function exec(array $command, string $cwd): string
    {
        $result = Process::path($cwd)->timeout(900)->run($command);
        if (! $result->successful()) {
            throw new RuntimeException(implode(' ', $command)." failed:\n".trim($result->errorOutput()."\n".$result->output()));
        }

        return trim($result->output());
    }
}
