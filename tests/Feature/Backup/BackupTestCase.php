<?php

namespace Tests\Feature\Backup;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Restores rebuild the whole schema, which SQLite cannot do with foreign keys
 * switched off inside the per-test transaction of RefreshDatabase. These tests
 * migrate a fresh in-memory database for every test instead.
 */
abstract class BackupTestCase extends TestCase
{
    use DatabaseMigrations;

    protected bool $seed = true;

    protected string $seeder = DatabaseSeeder::class;

    protected string $backupDir;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        file_put_contents(config('ticket.install_lock'), '{}');
        $this->beforeApplicationDestroyed(fn () => @unlink(config('ticket.install_lock')));

        Storage::fake('local');
        $this->backupDir = storage_path('framework/testing/backups-'.uniqid());
        config(['ticket.backup.path' => $this->backupDir, 'ticket.backup.passphrase' => null]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->backupDir));

        $this->admin = User::factory()->admin()->create(['email' => 'ada@example.com', 'password' => 'CorrectHorse42', 'mfa_enabled' => false]);
    }

    protected function tearDown(): void
    {
        // A failed restore must never leave the developer's app in maintenance mode.
        if (app()->maintenanceMode()->active()) {
            app()->maintenanceMode()->deactivate();
        }

        parent::tearDown();
    }
}
