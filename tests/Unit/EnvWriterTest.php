<?php

namespace Tests\Unit;

use App\Support\EnvWriter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class EnvWriterTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($this->path, "APP_NAME=Laravel\n# DB_HOST=127.0.0.1\nOTHER=keep\n");
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function test_replaces_uncomments_and_appends(): void
    {
        (new EnvWriter($this->path))->set([
            'APP_NAME' => 'My Desk',
            'DB_HOST' => 'db.local',
            'NEW_FLAG' => true,
        ]);

        $this->assertSame(
            "APP_NAME=\"My Desk\"\nDB_HOST=db.local\nOTHER=keep\nNEW_FLAG=true\n",
            file_get_contents($this->path),
        );
    }

    public function test_quotes_and_escapes_special_characters(): void
    {
        (new EnvWriter($this->path))->set(['DB_PASSWORD' => 'p@ss"w$rd#1\\']);

        $this->assertStringContainsString('DB_PASSWORD="p@ss\\"w\\$rd#1\\\\"', file_get_contents($this->path));
    }

    public function test_rejects_line_breaks(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new EnvWriter($this->path))->set(['APP_NAME' => "x\nAPP_KEY=evil"]);
    }
}
