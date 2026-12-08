<?php

namespace App\Backup;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Dumps and restores the database in plain PHP (no sqlite3/mysqldump binaries):
 * the schema as the database's own CREATE statements, the rows as JSON lines.
 * Values that are not valid UTF-8 are stored as {"$b64": "..."}.
 */
class DatabaseSnapshot
{
    /** Volatile tables: their rows are never backed up and are empty after a restore. */
    public const SKIP_DATA = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'];

    private function db(): Connection
    {
        return DB::connection();
    }

    public function driver(): string
    {
        return $this->db()->getDriverName();
    }

    /**
     * @return list<array{type: string, name: string, sql: string}>
     */
    public function schema(): array
    {
        return match ($this->driver()) {
            'sqlite' => array_map(fn ($row) => ['type' => $row->type, 'name' => $row->name, 'sql' => $row->sql], $this->db()->select(
                "select type, name, sql from sqlite_master where sql is not null and name not like 'sqlite_%' order by case type when 'table' then 0 when 'index' then 1 else 2 end, name"
            )),
            'mysql', 'mariadb' => array_map(function ($table) {
                $create = (array) $this->db()->selectOne('show create table `'.str_replace('`', '``', $table).'`');

                return ['type' => 'table', 'name' => $table, 'sql' => (string) ($create['Create Table'] ?? array_values($create)[1])];
            }, $this->tables()),
            default => throw new RuntimeException('Backups support SQLite and MySQL/MariaDB only.'),
        };
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        return match ($this->driver()) {
            'sqlite' => array_map(fn ($r) => $r->name, $this->db()->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name")),
            'mysql', 'mariadb' => array_values(array_map(fn ($r) => array_values((array) $r)[0], array_filter(
                $this->db()->select('show full tables'),
                fn ($r) => (array_values((array) $r)[1] ?? '') === 'BASE TABLE',
            ))),
            default => throw new RuntimeException('Backups support SQLite and MySQL/MariaDB only.'),
        };
    }

    /**
     * Writes <dir>/<table>.jsonl for every table with data to keep.
     *
     * @return array<string, int> rows per table
     */
    public function dumpData(string $dir): array
    {
        $counts = [];

        foreach ($this->tables() as $table) {
            if (in_array($table, self::SKIP_DATA, true)) {
                continue;
            }

            $handle = fopen("{$dir}/{$table}.jsonl", 'wb');
            $count = 0;

            foreach ($this->db()->table($table)->cursor() as $row) {
                fwrite($handle, json_encode(array_map(self::encodeValue(...), (array) $row), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");
                $count++;
            }

            fclose($handle);
            $counts[$table] = $count;
        }

        return $counts;
    }

    /**
     * Replaces the whole database with the snapshot. SQLite runs it in one
     * transaction; MySQL cannot roll back DDL, so the caller keeps a safety backup.
     *
     * @param  list<array{type: string, name: string, sql: string}>  $schema
     * @param  callable(string): ?string  $rowsFile  path of a table's .jsonl, or null
     */
    public function restore(array $schema, callable $rowsFile): void
    {
        $db = $this->db();
        $sqlite = $this->driver() === 'sqlite';

        $db->getSchemaBuilder()->disableForeignKeyConstraints();

        try {
            $work = function () use ($db, $schema, $rowsFile) {
                foreach ($this->tables() as $table) {
                    $db->statement($this->dropStatement($table));
                }

                foreach ($schema as $object) {
                    $db->statement($object['sql']);
                }

                foreach ($schema as $object) {
                    if ($object['type'] === 'table' && ($file = $rowsFile($object['name']))) {
                        $this->load($object['name'], $file);
                    }
                }
            };

            $sqlite ? $db->transaction($work) : $work();
        } finally {
            $db->getSchemaBuilder()->enableForeignKeyConstraints();
        }
    }

    private function load(string $table, string $file): void
    {
        $handle = fopen($file, 'rb');
        $batch = [];
        $batchSize = 200;

        while (($line = fgets($handle)) !== false) {
            if (trim($line) === '') {
                continue;
            }

            $row = array_map(self::decodeValue(...), json_decode($line, true, 512, JSON_THROW_ON_ERROR));
            // Stay below the bound-parameter limits (SQLite 32766, MySQL 65535).
            $batchSize = max(1, min(200, intdiv(30000, max(1, count($row)))));
            $batch[] = $row;

            if (count($batch) >= $batchSize) {
                $this->db()->table($table)->insert($batch);
                $batch = [];
            }
        }

        if ($batch) {
            $this->db()->table($table)->insert($batch);
        }

        fclose($handle);
    }

    private function dropStatement(string $table): string
    {
        return $this->driver() === 'sqlite'
            ? 'drop table if exists "'.str_replace('"', '""', $table).'"'
            : 'drop table if exists `'.str_replace('`', '``', $table).'`';
    }

    public static function encodeValue(mixed $value): mixed
    {
        return is_string($value) && ! mb_check_encoding($value, 'UTF-8') ? ['$b64' => base64_encode($value)] : $value;
    }

    public static function decodeValue(mixed $value): mixed
    {
        return is_array($value) && array_keys($value) === ['$b64'] ? base64_decode($value['$b64'], true) : $value;
    }
}
