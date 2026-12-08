<?php

namespace Tests\Feature\Backup;

use App\Backup\BackupManager;
use App\Release\Release;
use App\Release\Updater;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Feature\Admin\BuildsReleases;

/** A failed update restores the database from the backup it took first: needs a fresh database per test. */
class UpdateRollbackTest extends BackupTestCase
{
    use BuildsReleases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReleases();
    }

    protected function tearDown(): void
    {
        $this->tearDownReleases();
        parent::tearDown();
    }

    public function test_a_failure_puts_back_the_files_and_the_database(): void
    {
        $this->installFirstVersion();
        $package = $this->receive($this->nextVersion());

        // The database update half runs, then fails.
        $updater = new class(app(BackupManager::class)) extends Updater
        {
            protected function stepMigrate(array &$state): bool
            {
                DB::table('migrations')->insert(['migration' => '2099_01_01_000000_half_done', 'batch' => 99]);

                throw new RuntimeException('Table already exists.');
            }
        };

        $updater->prepare($package);
        $updater->start();
        $state = $updater->runAll();

        $this->assertSame('failed', $state['status']);
        $this->assertSame('migrate', $state['failed_step']);
        $this->assertSame('Table already exists.', $state['error']);
        $this->assertTrue($state['rolled_back']);
        $this->assertTrue($state['database_restored'] ?? false, $state['rollback_error'] ?? '');
        $this->assertArrayNotHasKey('rollback_error', $state);

        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertSame('1.0.0', Release::version());
        $this->assertSame('<?php // old', file_get_contents("{$this->host}/app/Old.php"));
        $this->assertFileDoesNotExist("{$this->host}/app/New.php");
        $this->assertSame('<?php return [1];', file_get_contents("{$this->host}/config/x.php"));
        $this->assertFalse(DB::table('migrations')->where('migration', '2099_01_01_000000_half_done')->exists());
        $this->assertDirectoryDoesNotExist("{$this->dir}/inbox/rollback");
    }
}
