<?php

namespace App\Console\Commands;

use App\Backup\BackupManager;
use App\Support\JobLog;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

class BackupCommand extends Command
{
    protected $signature = 'ticket:backup
        {action=create : create | list | verify}
        {file? : Backup file name (for verify)}
        {--passphrase= : Encrypt and include .env with this passphrase (default: TICKET_BACKUP_PASSPHRASE)}
        {--keep= : After creating, keep only the newest N backups}
        {--scheduled : Run as the nightly job: honours the backup settings and their retention}';

    protected $description = 'Create, list or verify backups (database, stored files and optionally the encrypted .env)';

    public function handle(BackupManager $backups, Settings $settings): int
    {
        try {
            return match ($this->argument('action')) {
                'create' => $this->create($backups, $settings),
                'list' => $this->list($backups),
                'verify' => $this->verify($backups),
                default => $this->reject('Unknown action. Use create, list or verify.'),
            };
        } catch (Throwable $e) {
            if ($this->option('scheduled')) {
                JobLog::channel()->error('Nightly backup failed.', ['error' => JobLog::error($e)]);
            }

            return $this->reject($e->getMessage());
        }
    }

    private function create(BackupManager $backups, Settings $settings): int
    {
        if ($this->option('scheduled') && ! $settings->get('backup_enabled', true)) {
            $this->line('Scheduled backups are switched off.');
            JobLog::channel()->info('Nightly backup skipped: switched off in Administration → Backups.');

            return self::SUCCESS;
        }

        $path = $backups->create($this->option('passphrase'));
        $manifest = $backups->manifest($path);

        $this->components->info('Backup written: '.$path);
        $this->components->twoColumnDetail('Size', number_format(filesize($path) / 1048576, 2).' MB');
        $this->components->twoColumnDetail('Tables / rows', count($manifest['tables']).' / '.array_sum($manifest['tables']));
        $this->components->twoColumnDetail('Files', (string) $manifest['files']);
        $this->components->twoColumnDetail('.env included (encrypted)', $manifest['env'] ? 'yes' : 'no - set TICKET_BACKUP_PASSPHRASE to include it');

        $deleted = [];
        $keep = $this->option('keep') ?? ($this->option('scheduled') ? $settings->get('backup_keep', 14) : null);
        if ($keep !== null) {
            foreach ($deleted = $backups->prune((int) $keep) as $name) {
                $this->line("Deleted old backup {$name}");
            }
        }

        if ($this->option('scheduled')) {
            JobLog::channel()->info('Nightly backup created.', array_filter([
                'file' => basename($path),
                'size' => filesize($path),
                'rows' => array_sum($manifest['tables']),
                'files' => $manifest['files'],
                'env' => $manifest['env'] ? 'included' : 'not included (no passphrase)',
                'deleted_old' => $deleted ?: null,
            ], fn ($v) => $v !== null));
        }

        return self::SUCCESS;
    }

    private function list(BackupManager $backups): int
    {
        $rows = array_map(fn ($b) => [
            $b['name'],
            number_format($b['size'] / 1048576, 2).' MB',
            LocalTime::format(Carbon::createFromTimestamp($b['created'])),
            $b['manifest'] ? ($b['manifest']['env'] ? 'yes' : 'no') : 'unreadable',
        ], $backups->list());

        $this->table(['File', 'Size', 'Created', '.env'], $rows);
        $this->line('Folder: '.$backups->dir());

        return self::SUCCESS;
    }

    private function verify(BackupManager $backups): int
    {
        $manifest = $backups->verify($backups->path((string) $this->argument('file')));
        $this->components->info('The backup is complete and undamaged ('.$manifest['created_at'].', '.$manifest['driver'].').');

        return self::SUCCESS;
    }

    private function reject(string $message): int
    {
        $this->components->error($message);

        return self::FAILURE;
    }
}
