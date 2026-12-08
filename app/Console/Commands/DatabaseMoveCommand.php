<?php

namespace App\Console\Commands;

use App\Backup\DatabaseTransfer;
use Illuminate\Console\Command;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;

class DatabaseMoveCommand extends Command
{
    protected $signature = 'ticket:db-move
        {driver : sqlite or mysql}
        {--path= : SQLite: database file (default database/database.sqlite)}
        {--host=localhost : MySQL: server}
        {--port=3306 : MySQL: port}
        {--database= : MySQL: database name}
        {--username= : MySQL: user}
        {--password= : MySQL: password (asked for when omitted)}
        {--replace : Delete tables that already exist in the target database}
        {--force : Do not ask for confirmation}';

    protected $description = 'Copy all data to another database (e.g. SQLite to MySQL) and switch .env to it';

    public function handle(DatabaseTransfer $transfer): int
    {
        $driver = (string) $this->argument('driver');
        if (! in_array($driver, ['sqlite', 'mysql'], true)) {
            $this->components->error('The driver must be sqlite or mysql.');

            return self::FAILURE;
        }

        $target = ['driver' => $driver] + ($driver === 'sqlite'
            ? ['path' => $this->option('path')]
            : [
                'host' => (string) $this->option('host'),
                'port' => (int) $this->option('port'),
                'database' => (string) $this->option('database'),
                'username' => (string) $this->option('username'),
                'password' => $this->option('password') ?? ($this->input->isInteractive() ? password('Database password') : ''),
            ]);

        if ($driver === 'mysql' && ($target['database'] === '' || $target['username'] === '')) {
            $this->components->error('--database and --username are required for MySQL.');

            return self::FAILURE;
        }

        try {
            $current = $transfer->current();
            $info = $transfer->inspect($target);

            $this->components->twoColumnDetail('From', $current['driver'].': '.$current['location']);
            $this->components->twoColumnDetail('To', $info['location']);
            $this->components->twoColumnDetail('Rows', number_format($current['rows']));
            if ($info['tables'] && ! $this->option('replace')) {
                $this->components->error("The target already contains {$info['tables']} table(s). Add --replace to delete them.");

                return self::FAILURE;
            }

            if (! $this->option('force') && ! confirm('Copy everything and switch this system to the target database?', default: false)) {
                $this->line('Cancelled.');

                return self::FAILURE;
            }

            $this->line('Moving... the site is in maintenance mode meanwhile.');
            $result = $transfer->move($target, (bool) $this->option('replace'), fn (string $table) => $this->line("  {$table}", verbosity: 'v'));
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Moved '.number_format(array_sum($result['tables'])).' rows. .env now points to the new database.');
        $this->line('Old .env: '.$result['env_backup'].'. Restart PHP-FPM / the web server so every worker reads the new .env.');

        return self::SUCCESS;
    }
}
