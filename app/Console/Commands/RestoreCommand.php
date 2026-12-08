<?php

namespace App\Console\Commands;

use App\Backup\BackupManager;
use Illuminate\Console\Command;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;

class RestoreCommand extends Command
{
    protected $signature = 'ticket:restore
        {file : Backup file name in the backup folder, or a path to a .zip}
        {--with-env : Also restore the encrypted .env (needs the passphrase)}
        {--passphrase= : Passphrase for the encrypted .env}
        {--ignore-key : Restore even though the backup was made with a different APP_KEY}
        {--no-safety : Skip the automatic safety backup of the current state}
        {--force : Do not ask for confirmation}';

    protected $description = 'Replace the database and stored files with a backup (takes a safety backup first)';

    public function handle(BackupManager $backups): int
    {
        try {
            $file = (string) $this->argument('file');
            $path = is_file($file) ? realpath($file) : $backups->path($file);

            $passphrase = $this->option('passphrase');
            if ($this->option('with-env') && blank($passphrase) && $this->input->isInteractive()) {
                $passphrase = password('Backup passphrase');
            }

            $manifest = $backups->check($path, $passphrase, (bool) $this->option('with-env'), (bool) $this->option('ignore-key'));

            $this->components->twoColumnDetail('Backup', basename($path));
            $this->components->twoColumnDetail('Created', (string) $manifest['created_at']);
            $this->components->twoColumnDetail('System', (string) ($manifest['app_name'] ?? '?'));
            $this->components->twoColumnDetail('Rows / files', array_sum($manifest['tables']).' / '.$manifest['files']);

            if (! $this->option('force') && ! confirm('This replaces ALL current tickets, users, settings and files. Continue?', default: false)) {
                $this->line('Cancelled.');

                return self::FAILURE;
            }

            $this->line('Restoring... the site is in maintenance mode meanwhile.');
            $result = $backups->restore($path, $passphrase, (bool) $this->option('with-env'), (bool) $this->option('ignore-key'), ! $this->option('no-safety'));
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Restore complete. Everyone has been signed out.');
        if ($result['safety']) {
            $this->line('The previous state was saved as '.basename($result['safety']).'.');
        }
        if ($this->option('with-env')) {
            $this->components->warn('.env was replaced (old copy: .env.before-restore). Restart PHP-FPM / the web server so every worker reads it.');
        }

        return self::SUCCESS;
    }
}
