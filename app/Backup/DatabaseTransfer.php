<?php

namespace App\Backup;

use App\Support\EnvWriter;
use App\Support\Installer;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Moves all data to another database (SQLite <-> MySQL/MariaDB, or to another
 * server of the same kind) and then switches .env over to it.
 *
 * The current database is only read, never changed, and .env is written last:
 * if anything fails, the system simply keeps running on the old database.
 */
class DatabaseTransfer
{
    public const CONNECTION = 'transfer_target';

    /** Never copied: sessions and cache are rebuilt, and migrate writes its own table. */
    public const SKIP = ['migrations', 'sessions', 'cache', 'cache_locks'];

    public function __construct(private readonly Installer $installer) {}

    /**
     * Facts about the database in use.
     *
     * @return array{driver: string, location: string, size: ?int, tables: int, rows: int, pending: list<string>}
     */
    public function current(): array
    {
        $db = DB::connection();
        $driver = $db->getDriverName();
        $config = $db->getConfig();
        $snapshot = new DatabaseSnapshot;
        $tables = $snapshot->tables();

        return [
            'driver' => $driver,
            'location' => $driver === 'sqlite'
                ? (string) $config['database']
                : sprintf('%s@%s:%s/%s', $config['username'] ?? '', $config['host'] ?? '', $config['port'] ?? '', $config['database'] ?? ''),
            'size' => $driver === 'sqlite' && is_file((string) $config['database']) ? (int) filesize((string) $config['database']) : null,
            'tables' => count($tables),
            'rows' => array_sum(array_map(fn ($t) => $db->table($t)->count(), $tables)),
            'pending' => $this->pendingMigrations(),
        ];
    }

    /**
     * Migrations that exist as files but have not run yet (after an update).
     *
     * @return list<string>
     */
    public function pendingMigrations(): array
    {
        $migrator = app('migrator');

        if (! $migrator->repositoryExists()) {
            return [];
        }

        $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));

        return array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
    }

    public function runPendingMigrations(): string
    {
        Artisan::call('migrate', ['--force' => true]);

        return trim(Artisan::output());
    }

    /**
     * Connects to the target and describes it. Throws when it cannot be used.
     *
     * @param  array<string, mixed>  $target  driver, path (SQLite) or host/port/database/username/password
     * @return array{driver: string, location: string, tables: int}
     */
    public function inspect(array $target): array
    {
        $connection = $this->connect($target);

        try {
            $connection->getPdo();
        } catch (Throwable $e) {
            throw new RuntimeException(__('admin.database.connect_failed', ['error' => $e->getMessage()]), 0, $e);
        }

        if ($this->isCurrentDatabase($connection)) {
            throw new RuntimeException(__('admin.database.same_database'));
        }

        return [
            'driver' => $target['driver'],
            'location' => $this->describe($target),
            'tables' => count($this->tablesOf($connection)),
        ];
    }

    /**
     * Copies everything to the target and switches .env to it.
     *
     * @param  array<string, mixed>  $target
     * @param  callable(string): void|null  $progress  receives the table being copied
     * @return array{tables: array<string, int>, env_backup: string}
     */
    public function move(array $target, bool $replace = false, ?callable $progress = null): array
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        if ($pending = $this->pendingMigrations()) {
            throw new RuntimeException(__('admin.database.pending_first', ['count' => count($pending)]));
        }

        $info = $this->inspect($target);
        if ($info['tables'] > 0 && ! $replace) {
            throw new RuntimeException(__('admin.database.target_not_empty', ['count' => $info['tables']]));
        }

        $maintenance = app()->maintenanceMode();
        $wasDown = $maintenance->active();
        if (! $wasDown) {
            // Nothing may be written to the old database while it is copied.
            $maintenance->activate(['time' => time(), 'retry' => 60, 'status' => 503, 'secret' => null, 'redirect' => null, 'refresh' => null, 'template' => null, 'except' => []]);
        }

        try {
            $connection = $this->connect($target);
            $this->dropTables($connection);

            // The target's own schema, built by the migrations for its database type.
            Artisan::call('migrate', ['--database' => self::CONNECTION, '--force' => true]);

            $copied = $this->copy($connection, $progress);

            $envBackup = $this->switchEnvironment($target);
        } catch (Throwable $e) {
            Log::error('Database move failed; still using the old database.', ['target' => $info['location'], 'error' => $e->getMessage()]);

            throw new RuntimeException(__('admin.database.move_failed', ['error' => $e->getMessage()]), 0, $e);
        } finally {
            DB::purge(self::CONNECTION);
            if (! $wasDown) {
                $maintenance->deactivate();
            }
        }

        Log::warning('Database moved.', ['to' => $info['location'], 'rows' => array_sum($copied)]);

        return ['tables' => $copied, 'env_backup' => $envBackup];
    }

    /**
     * @return array<string, int> rows per table
     */
    private function copy(Connection $target, ?callable $progress): array
    {
        $source = DB::connection();
        $targetTables = $this->tablesOf($target);
        $tables = array_values(array_diff(array_intersect((new DatabaseSnapshot)->tables(), $targetTables), self::SKIP));
        $copied = [];

        // SQLite ignores the foreign key switch inside a transaction: switch it first.
        $target->getSchemaBuilder()->disableForeignKeyConstraints();

        try {
            $target->transaction(function () use ($source, $target, $tables, $progress, &$copied) {
                foreach ($tables as $table) {
                    $progress && $progress($table);

                    // Rows the migrations seeded (statuses, themes, …) are replaced by the real ones.
                    $target->table($table)->delete();

                    $columns = array_flip($target->getSchemaBuilder()->getColumnListing($table));
                    $batchSize = max(1, min(500, intdiv(30000, max(1, count($columns)))));
                    $batch = [];
                    $count = 0;

                    foreach ($source->table($table)->cursor() as $row) {
                        $batch[] = array_intersect_key((array) $row, $columns);
                        $count++;

                        if (count($batch) >= $batchSize) {
                            $target->table($table)->insert($batch);
                            $batch = [];
                        }
                    }

                    if ($batch) {
                        $target->table($table)->insert($batch);
                    }

                    $copied[$table] = $count;
                }
            });
        } finally {
            $target->getSchemaBuilder()->enableForeignKeyConstraints();
        }

        foreach ($copied as $table => $count) {
            $found = $target->table($table)->count();
            if ($found !== $count) {
                throw new RuntimeException("Table {$table}: copied {$count} rows but the target holds {$found}.");
            }
        }

        return $copied;
    }

    /**
     * Empties the target one table at a time. (migrate:fresh would truncate a
     * SQLite file underneath the open connection instead.)
     */
    private function dropTables(Connection $target): void
    {
        $schema = $target->getSchemaBuilder();
        $schema->disableForeignKeyConstraints();

        try {
            foreach ($this->tablesOf($target) as $table) {
                $schema->drop($table);
            }
        } finally {
            $schema->enableForeignKeyConstraints();
        }
    }

    /**
     * Points .env at the new database; the old .env is kept next to it.
     *
     * @param  array<string, mixed>  $target
     */
    private function switchEnvironment(array $target): string
    {
        $path = config('ticket.env_path');
        $backup = $path.'.before-database-move';

        if (is_file($path) && ! copy($path, $backup)) {
            throw new RuntimeException("Could not save a copy of {$path}.");
        }

        $values = $target['driver'] === 'sqlite'
            ? ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $this->sqlitePath($target)]
            : [
                'DB_CONNECTION' => $target['driver'],
                'DB_HOST' => $target['host'],
                'DB_PORT' => (int) $target['port'],
                'DB_DATABASE' => $target['database'],
                'DB_USERNAME' => $target['username'],
                'DB_PASSWORD' => $target['password'] ?? '',
            ];

        (new EnvWriter($path))->set($values);

        if (is_file(app()->getCachedConfigPath())) {
            Artisan::call('config:clear');
        }

        return $backup;
    }

    /**
     * Registers the target as its own connection, based on the stock settings for its driver.
     *
     * @param  array<string, mixed>  $target
     */
    private function connect(array $target): Connection
    {
        $driver = $target['driver'];
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException('Only SQLite and MySQL/MariaDB are supported.');
        }

        $config = config("database.connections.{$driver}");

        if ($driver === 'sqlite') {
            $path = $this->sqlitePath($target);
            if ($error = $this->installer->testDatabase(['driver' => 'sqlite', 'path' => $path])) {
                throw new RuntimeException($error);
            }
            if (! is_file($path)) {
                touch($path);
            }
            $config = array_merge($config, ['database' => $path, 'url' => null]);
        } else {
            $config = array_merge($config, [
                'url' => null,
                'host' => $target['host'],
                'port' => (int) $target['port'],
                'database' => $target['database'],
                'username' => $target['username'],
                'password' => $target['password'] ?? '',
            ]);
        }

        config(['database.connections.'.self::CONNECTION => $config]);
        DB::purge(self::CONNECTION);

        return DB::connection(self::CONNECTION);
    }

    /**
     * Whether the target is in fact the database in use (another host name for
     * the same server, the same file through another path, …): a table created
     * on the current connection would then show up on the target.
     */
    private function isCurrentDatabase(Connection $target): bool
    {
        $probe = 'transfer_probe_'.Str::lower(Str::random(12));
        $schema = DB::connection()->getSchemaBuilder();
        $schema->create($probe, fn ($table) => $table->id());

        try {
            return $target->getSchemaBuilder()->hasTable($probe);
        } finally {
            $schema->drop($probe);
        }
    }

    /**
     * @return list<string>
     */
    private function tablesOf(Connection $connection): array
    {
        // MySQL lists the tables of every database on the server unless told which one.
        $schema = $connection->getDriverName() === 'sqlite' ? null : $connection->getDatabaseName();

        return array_values(array_filter(
            array_map(fn ($t) => $t['name'], $connection->getSchemaBuilder()->getTables($schema)),
            fn ($name) => ! str_starts_with($name, 'sqlite_'),
        ));
    }

    /**
     * @param  array<string, mixed>  $target
     */
    public function describe(array $target): string
    {
        return $target['driver'] === 'sqlite'
            ? 'SQLite: '.$this->sqlitePath($target)
            : sprintf('%s: %s@%s:%s/%s', $target['driver'] === 'mariadb' ? 'MariaDB' : 'MySQL', $target['username'], $target['host'], $target['port'], $target['database']);
    }

    /**
     * @param  array<string, mixed>  $target
     */
    private function sqlitePath(array $target): string
    {
        $path = trim((string) ($target['path'] ?? ''));

        if ($path === '') {
            return database_path('database.sqlite');
        }

        // Relative paths are relative to the project, as Laravel reads DB_DATABASE.
        return preg_match('#^([a-z]:)?[\\\\/]#i', $path) ? $path : base_path($path);
    }
}
