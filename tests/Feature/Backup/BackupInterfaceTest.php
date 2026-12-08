<?php

namespace Tests\Feature\Backup;

use App\Backup\BackupManager;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;

class BackupInterfaceTest extends BackupTestCase
{
    private function latest(): string
    {
        return app(BackupManager::class)->list()[0]['name'];
    }

    public function test_commands_create_list_verify_and_restore(): void
    {
        $this->artisan('ticket:backup')->expectsOutputToContain('Backup written')->assertSuccessful();
        $name = $this->latest();

        $this->artisan('ticket:backup', ['action' => 'list'])->expectsOutputToContain($name)->assertSuccessful();
        $this->artisan('ticket:backup', ['action' => 'verify', 'file' => $name])->expectsOutputToContain('complete and undamaged')->assertSuccessful();
        $this->artisan('ticket:backup', ['action' => 'verify', 'file' => '../../.env'])->assertFailed();

        User::factory()->create(['email' => 'later@example.com']);
        $this->artisan('ticket:restore', ['file' => $name, '--force' => true, '--no-safety' => true])
            ->expectsOutputToContain('Restore complete')
            ->assertSuccessful();
        $this->assertDatabaseMissing('users', ['email' => 'later@example.com']);
    }

    public function test_scheduled_backups_follow_the_settings(): void
    {
        app(Settings::class)->set('backup_enabled', false);
        $this->artisan('ticket:backup', ['--scheduled' => true])->expectsOutputToContain('switched off')->assertSuccessful();
        $this->assertSame([], app(BackupManager::class)->list());

        app(Settings::class)->set('backup_enabled', true);
        app(Settings::class)->set('backup_keep', 1);
        $this->artisan('ticket:backup', ['--scheduled' => true])->assertSuccessful();
        $this->travel(2)->seconds();
        $this->artisan('ticket:backup', ['--scheduled' => true])->expectsOutputToContain('Deleted old backup')->assertSuccessful();
        $this->assertCount(1, app(BackupManager::class)->list());
    }

    public function test_admin_page_create_settings_and_access(): void
    {
        $operator = User::factory()->operator()->create(['mfa_enabled' => false]);
        $this->actingAs($operator)->get(route('admin.backups.index'))->assertForbidden();
        $this->flushSession();

        $this->actingAs($this->admin)->get(route('admin.backups.index'))->assertOk()->assertSee(__('admin.backups.none'));
        $this->actingAs($this->admin)->post(route('admin.backups.store'))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get(route('admin.backups.index'))->assertSee($this->latest());

        $this->actingAs($this->admin)->put(route('admin.backups.settings'), ['backup_enabled' => '1', 'backup_time' => '03:15', 'backup_keep' => '7'])->assertSessionHasNoErrors();
        $this->assertSame('03:15', app(Settings::class)->get('backup_time'));
        $this->actingAs($this->admin)->put(route('admin.backups.settings'), ['backup_time' => '25:00', 'backup_keep' => '0'])->assertSessionHasErrors(['backup_time', 'backup_keep']);
    }

    public function test_download_requires_the_password(): void
    {
        $this->actingAs($this->admin)->post(route('admin.backups.store'));
        $name = $this->latest();

        $this->actingAs($this->admin)->post(route('admin.backups.download', $name), ['password' => 'wrong'])->assertSessionHasErrors("download-{$name}");
        $this->actingAs($this->admin)->post(route('admin.backups.download', $name), ['password' => 'CorrectHorse42'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/zip')
            ->assertDownload($name);
        $this->actingAs($this->admin)->post(route('admin.backups.download', 'nope.zip'), ['password' => 'CorrectHorse42'])->assertNotFound();
    }

    public function test_restore_from_the_panel_signs_everyone_out(): void
    {
        $this->actingAs($this->admin)->post(route('admin.backups.store'));
        $name = $this->latest();
        $ticketCount = Ticket::count();
        Ticket::query()->delete();
        User::factory()->create(['email' => 'later@example.com']);

        $this->actingAs($this->admin)->post(route('admin.backups.restore', $name), ['password' => 'CorrectHorse42', 'confirm' => 'restore'])
            ->assertSessionHasErrors('confirm');
        $this->actingAs($this->admin)->post(route('admin.backups.restore', $name), ['password' => 'nope', 'confirm' => 'RESTORE'])
            ->assertSessionHasErrors("restore-{$name}");
        $this->assertDatabaseHas('users', ['email' => 'later@example.com']);

        $this->actingAs($this->admin)->post(route('admin.backups.restore', $name), ['password' => 'CorrectHorse42', 'confirm' => 'RESTORE'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'later@example.com']);
        $this->assertSame($ticketCount, Ticket::count());
        $this->assertCount(2, app(BackupManager::class)->list()); // original + safety backup
    }

    public function test_upload_accepts_only_valid_backups(): void
    {
        $path = app(BackupManager::class)->create();
        $copy = sys_get_temp_dir().'/moved-'.uniqid().'.zip';
        copy($path, $copy);

        $this->actingAs($this->admin)->post(route('admin.backups.upload'), ['backup' => new UploadedFile($copy, 'From old server.zip', 'application/zip', null, true)])
            ->assertSessionHasNoErrors();
        $this->assertTrue(collect(app(BackupManager::class)->list())->contains(fn ($b) => str_starts_with($b['name'], 'uploaded-') && str_ends_with($b['name'], '-from-old-server.zip')));

        $this->actingAs($this->admin)->post(route('admin.backups.upload'), ['backup' => UploadedFile::fake()->createWithContent('evil.zip', 'not a zip')])
            ->assertSessionHasErrors('backup');
        @unlink($copy);
    }
}
