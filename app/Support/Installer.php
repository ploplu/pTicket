<?php

namespace App\Support;

use App\Enums\UserType;
use App\Models\Group;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Performs the one-time setup shared by the web installer and `ticket:install`.
 */
class Installer
{
    public const LOGO_MAX_WIDTH = 640;

    public const LOGO_MAX_HEIGHT = 160;

    public const REQUIRED_EXTENSIONS =['pdo', 'openssl', 'mbstring', 'intl', 'gd', 'zip', 'fileinfo', 'curl', 'tokenizer', 'xml', 'ctype'];

    public function isInstalled(): bool
    {
        return is_file(config('ticket.install_lock'));
    }

    /**
     * @return list<array{label: string, ok: bool, required: bool}>
     */
    public function requirements(): array
    {
        $checks = [
            ['label' => 'PHP >= 8.2 (found '.PHP_VERSION.')', 'ok' => version_compare(PHP_VERSION, '8.2.0', '>='), 'required' => true],
        ];

        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            $checks[] = ['label' => "PHP extension: {$extension}", 'ok' => extension_loaded($extension), 'required' => true];
        }

        $checks[] = ['label' => 'PDO driver: sqlite or mysql', 'ok' => extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'), 'required' => true];
        $checks[] = ['label' => 'PHP extension: sodium (encrypted backups)', 'ok' => extension_loaded('sodium'), 'required' => false];
        $checks[] = ['label' => 'Application key is set', 'ok' => filled(config('app.key')), 'required' => true];

        foreach ([storage_path(), base_path('bootstrap/cache'), database_path(), config('ticket.env_path')] as $path) {
            $writable = file_exists($path) ? is_writable($path) : is_writable(dirname($path));
            $checks[] = ['label' => 'Writable: '.$this->relative($path), 'ok' => $writable, 'required' => true];
        }

        return $checks;
    }

    public function requirementsMet(): bool
    {
        return collect($this->requirements())->every(fn ($check) => $check['ok'] || ! $check['required']);
    }

    /**
     * Returns null when a connection can be made, otherwise the error message.
     *
     * @param  array<string, mixed>  $db
     */
    public function testDatabase(array $db): ?string
    {
        try {
            if ($db['driver'] === 'sqlite') {
                $path = $this->sqlitePath($db);
                $directory = dirname($path);

                return is_dir($directory) && is_writable($directory) ? null : "Directory {$directory} is not writable.";
            }

            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['database']);
            new PDO($dsn, $db['username'], $db['password'] ?? '', [PDO::ATTR_TIMEOUT => 5]);

            return null;
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    /**
     * @param  array{
     *     db: array<string, mixed>,
     *     app_name: string,
     *     app_url: string,
     *     timezone?: string,
     *     force_https: bool,
     *     production: bool,
     *     admin_name: string,
     *     admin_email: string,
     *     admin_password: string,
     *     logo?: UploadedFile|string|null,
     * }  $data
     */
    public function install(array $data): User
    {
        if ($this->isInstalled()) {
            throw new RuntimeException('The application is already installed.');
        }

        $db = $data['db'];

        if ($error = $this->testDatabase($db)) {
            throw new RuntimeException("Database connection failed: {$error}");
        }

        // Work with the chosen database in memory; .env is written last (see below).
        $this->applyDatabaseConfig($db);

        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

        $admin = DB::transaction(function () use ($data) {
            $admin = User::create([
                'name' => $data['admin_name'],
                'email' => $data['admin_email'],
                'password' => $data['admin_password'],
                'type' => UserType::Admin,
                'mfa_enabled' => true,
            ]);
            $admin->forceFill(['email_verified_at' => now()])->save();

            if ($group = Group::where('name', 'Support')->first()) {
                $admin->groups()->attach($group);
            }

            return $admin;
        });

        // The settings store refuses to touch the database until the lock exists.
        $this->writeLock();

        $settings = app(Settings::class);
        $settings->set('app_name', $data['app_name']);
        $settings->set('timezone', $data['timezone'] ?? 'UTC');
        $settings->set('mfa_remember_days', 7);
        $settings->set('maintenance_mode', false);

        if (! empty($data['logo'])) {
            $this->storeLogo($data['logo'], $settings);
        }

        Artisan::call('config:clear');

        // Last on purpose: `php artisan serve` restarts its PHP process as soon as
        // .env changes, which would kill this request if anything still followed.
        try {
            $this->writeEnvironment($data);
        } catch (\Throwable $e) {
            @unlink(config('ticket.install_lock'));
            throw new RuntimeException('Could not write the .env file: '.$e->getMessage(), 0, $e);
        }

        return $admin;
    }

    /**
     * @param  UploadedFile|string  $logo  an upload or a local file path (CLI)
     */
    public function storeLogo(UploadedFile|string $logo, Settings $settings): void
    {
        $source = $logo instanceof UploadedFile ? $logo->getRealPath() : $logo;
        $info = @getimagesize($source);

        $extension = match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            default => throw new RuntimeException('The logo must be a PNG or JPG image.'),
        };

        if (filesize($source) > config('ticket.logo_max_kb') * 1024) {
            throw new RuntimeException('The logo is too large.');
        }

        Storage::disk('local')->delete(Storage::disk('local')->files('branding'));
        $path = "branding/logo.{$extension}";
        Storage::disk('local')->put($path, $this->reencodeLogo($source, $extension));

        $settings->set('logo_path', $path);
        $settings->set('logo_version', time());
    }

    /**
     * Re-encodes the logo with GD: drops metadata and anything smuggled after
     * the image data, and scales it down to at most LOGO_MAX_WIDTH x LOGO_MAX_HEIGHT.
     */
    private function reencodeLogo(string $source, string $extension): string
    {
        $bytes = file_get_contents($source);

        if (! extension_loaded('gd') || ! ($image = @imagecreatefromstring($bytes))) {
            return $bytes;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::LOGO_MAX_WIDTH / $width, self::LOGO_MAX_HEIGHT / $height);

        if ($scale < 1) {
            $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
            imagedestroy($image);
            $image = $resized;
        }

        imagesavealpha($image, true);
        ob_start();
        $extension === 'png' ? imagepng($image, null, 9) : imagejpeg($image, null, 90);
        imagedestroy($image);

        return (string) ob_get_clean();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeEnvironment(array $data): void
    {
        $db = $data['db'];

        $values = [
            'APP_NAME' => $data['app_name'],
            'APP_URL' => rtrim($data['app_url'], '/'),
            'APP_ENV' => $data['production'] ? 'production' : 'local',
            'APP_DEBUG' => ! $data['production'],
            'TICKET_FORCE_HTTPS' => (bool) $data['force_https'],
            'SESSION_SECURE_COOKIE' => (bool) $data['force_https'],
            'SESSION_ENCRYPT' => true,
            'DB_CONNECTION' => $db['driver'],
        ];

        if ($db['driver'] === 'sqlite') {
            $values['DB_DATABASE'] = $this->sqlitePath($db);
        } else {
            $values += [
                'DB_HOST' => $db['host'],
                'DB_PORT' => (int) $db['port'],
                'DB_DATABASE' => $db['database'],
                'DB_USERNAME' => $db['username'],
                'DB_PASSWORD' => $db['password'] ?? '',
            ];
        }

        (new EnvWriter(config('ticket.env_path')))->set($values);
    }

    /**
     * Points the running process at the chosen database so migrations can run
     * in the same request that collected the settings.
     *
     * @param  array<string, mixed>  $db
     */
    private function applyDatabaseConfig(array $db): void
    {
        if ($db['driver'] === 'sqlite') {
            $path = $this->sqlitePath($db);

            if ($path !== ':memory:' && ! is_file($path)) {
                touch($path);
            }

            config(['database.connections.sqlite.database' => $path]);
        } else {
            config([
                'database.connections.mysql.host' => $db['host'],
                'database.connections.mysql.port' => $db['port'],
                'database.connections.mysql.database' => $db['database'],
                'database.connections.mysql.username' => $db['username'],
                'database.connections.mysql.password' => $db['password'] ?? '',
            ]);
        }

        config(['database.default' => $db['driver']]);
        DB::purge($db['driver']);
        DB::setDefaultConnection($db['driver']);
    }

    private function writeLock(): void
    {
        $lock = config('ticket.install_lock');

        if (! is_dir(dirname($lock))) {
            mkdir(dirname($lock), 0755, true);
        }

        file_put_contents($lock, json_encode(['installed_at' => now()->toIso8601String()]));
    }

    /**
     * @param  array<string, mixed>  $db
     */
    private function sqlitePath(array $db): string
    {
        return filled($db['path'] ?? null) ? $db['path'] : database_path('database.sqlite');
    }

    private function relative(string $path): string
    {
        return ltrim(str_replace(base_path(), '', $path), '\\/') ?: '.';
    }
}
