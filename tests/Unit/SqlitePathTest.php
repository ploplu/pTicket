<?php

namespace Tests\Unit;

use App\Support\SqlitePath;
use PHPUnit\Framework\TestCase;

class SqlitePathTest extends TestCase
{
    public function test_relative_paths_do_not_depend_on_the_current_folder(): void
    {
        $root = dirname(__DIR__, 2);
        $marker = $root.'/storage/framework/sqlite-path-test.sqlite';
        touch($marker);
        $cwd = getcwd();

        try {
            chdir(sys_get_temp_dir());
            $expected = realpath($marker);

            // Written for the project folder, and for public/ (the website's working folder).
            $this->assertSame($expected, SqlitePath::resolve('storage/framework/sqlite-path-test.sqlite'));
            $this->assertSame($expected, SqlitePath::resolve('../storage/framework/sqlite-path-test.sqlite'));
        } finally {
            chdir($cwd);
            unlink($marker);
        }

        // Not created yet: relative to the project folder.
        $this->assertSame($root.'/database/new.sqlite', SqlitePath::resolve('database/new.sqlite'));
    }

    public function test_absolute_and_in_memory_paths_are_kept(): void
    {
        foreach ([':memory:', 'file::memory:?cache=shared', '/var/data/db.sqlite', 'D:\\data\\db.sqlite', 'C:/data/db.sqlite', ''] as $path) {
            $this->assertSame($path, SqlitePath::resolve($path));
        }
    }
}
