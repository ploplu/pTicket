<?php

namespace App\Console\Commands;

use App\Support\Installer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

class InstallCommand extends Command
{
    protected $signature = 'ticket:install
        {--db= : Database driver (sqlite or mysql)}
        {--db-path= : SQLite file path}
        {--db-host=127.0.0.1 : MySQL host}
        {--db-port=3306 : MySQL port}
        {--db-name= : MySQL database name}
        {--db-user= : MySQL username}
        {--db-password= : MySQL password}
        {--app-name= : System name}
        {--url= : Public URL}
        {--timezone= : Display timezone, e.g. Europe/Luxembourg}
        {--logo= : Path to a PNG or JPG logo}
        {--admin-name= : Administrator display name}
        {--admin-email= : Administrator email}
        {--admin-password= : Administrator password}
        {--no-https : Do not require HTTPS (local testing only)}
        {--dev : Install in local/debug mode instead of production}';

    protected $description = 'Install the ticket system: write .env, migrate, seed and create the first administrator';

    public function handle(Installer $installer): int
    {
        if ($installer->isInstalled()) {
            $this->components->error('Already installed. Delete '.config('ticket.install_lock').' to run the installer again.');

            return self::FAILURE;
        }

        if (! $installer->requirementsMet()) {
            foreach ($installer->requirements() as $check) {
                if (! $check['ok']) {
                    $this->components->twoColumnDetail($check['label'], $check['required'] ? '<fg=red>FAIL</>' : '<fg=yellow>WARN</>');
                }
            }
            $this->components->error('Requirements not met.');

            return self::FAILURE;
        }

        $driver = $this->option('db') ?? select('Database', ['sqlite' => 'SQLite', 'mysql' => 'MySQL / MariaDB'], 'sqlite');

        $db = $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'path' => $this->option('db-path') ?? text('SQLite file', default: database_path('database.sqlite'))]
            : [
                'driver' => 'mysql',
                'host' => $this->option('db-host'),
                'port' => (int) $this->option('db-port'),
                'database' => $this->option('db-name') ?? text('Database name', required: true),
                'username' => $this->option('db-user') ?? text('Database user', required: true),
                'password' => $this->option('db-password') ?? password('Database password'),
            ];

        $data = [
            'db' => $db,
            'app_name' => $this->option('app-name') ?? text('System name', default: 'Helpdesk', required: true),
            'app_url' => $this->option('url') ?? text('Public URL', default: config('app.url'), required: true),
            'timezone' => $this->option('timezone')
                ?? ($this->input->isInteractive() ? text('Timezone', default: date_default_timezone_get(), required: true) : date_default_timezone_get()),
            'logo' => $this->option('logo'),
            'force_https' => ! $this->option('no-https'),
            'production' => ! $this->option('dev'),
            'admin_name' => $this->option('admin-name') ?? text('Administrator name', required: true),
            'admin_email' => $this->option('admin-email') ?? text('Administrator email', required: true),
            'admin_password' => $this->option('admin-password') ?? password('Administrator password', required: true),
        ];

        $validator = Validator::make($data + ['db_driver' => $driver], [
            'db_driver' => ['required', 'in:sqlite,mysql'],
            'app_name' => ['required', 'string', 'max:60'],
            'app_url' => ['required', 'url:http,https'],
            'timezone' => ['required', 'timezone:all'],
            'logo' => ['nullable', 'string'],
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'email:rfc', 'max:255'],
            'admin_password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        if ($data['logo'] && ! is_file($data['logo'])) {
            $this->components->error("Logo file not found: {$data['logo']}");

            return self::FAILURE;
        }

        if ($data['force_https'] && $this->input->isInteractive() && ! str_starts_with($data['app_url'], 'https://')
            && ! confirm('HTTPS will be required but the URL is not https://. Continue?', default: false)) {
            return self::FAILURE;
        }

        try {
            $admin = $this->withProgress(fn () => $installer->install($data));
        } catch (Throwable $e) {
            $this->components->error('Installation failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Installed. Sign in as {$admin->email}.");
        $this->line('  Add the scheduler to cron / Task Scheduler: php artisan schedule:run (every minute).');

        return self::SUCCESS;
    }

    private function withProgress(callable $callback): mixed
    {
        $result = null;
        $this->components->task('Writing configuration, migrating and seeding', function () use ($callback, &$result) {
            $result = $callback();
        });

        return $result;
    }
}
