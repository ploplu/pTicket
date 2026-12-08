<?php

namespace Tests\Feature\Backup;

use App\Backup\BackupManager;
use App\Enums\TicketState;
use App\Models\MailAccount;
use App\Models\Queue;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class BackupRestoreTest extends BackupTestCase
{
    private function backups(): BackupManager
    {
        return app(BackupManager::class);
    }

    private function seedData(): Ticket
    {
        $customer = User::factory()->create(['email' => 'carl@customer.example', 'name' => 'Carl']);
        $ticket = Ticket::create([
            'number' => '20261020-0001', 'subject' => 'Printer on fire', 'queue_id' => Queue::first()->id,
            'status_id' => TicketStatus::forState(TicketState::Open)->id, 'customer_id' => $customer->id, 'last_activity_at' => now(),
        ]);
        $article = $ticket->articles()->create(['type' => 'inbound', 'body_text' => "Ünïcödé body\nline 2"]);
        Storage::disk('local')->put('attachments/2026/photo.jpg', "\xFF\xD8\xFF binary");
        $article->attachments()->create(['filename' => 'photo.jpg', 'mime' => 'image/jpeg', 'size' => 12, 'path' => 'attachments/2026/photo.jpg']);
        MailAccount::create(['name' => 'Box', 'email' => 'box@example.com', 'credentials' => ['password' => 'imap-secret']]);
        app(Settings::class)->set('app_name', 'Before');

        return $ticket;
    }

    /**
     * Copy of a backup with some entries replaced; checksums are updated unless told otherwise.
     *
     * @param  array<string, string>  $replace
     */
    private function tampered(string $path, array $replace, bool $fixChecksums = true, ?callable $manifest = null): string
    {
        $copy = $this->backupDir.'/tampered-'.uniqid().'.zip';
        copy($path, $copy);

        $zip = new ZipArchive;
        $zip->open($copy);
        $data = json_decode($zip->getFromName('manifest.json'), true);

        foreach ($replace as $entry => $content) {
            $zip->addFromString($entry, $content);
            if ($fixChecksums) {
                $data['checksums'][$entry] = hash('sha256', $content);
            }
        }

        if ($manifest) {
            $data = $manifest($data);
        }

        $zip->addFromString('manifest.json', json_encode($data));
        $zip->close();

        return $copy;
    }

    public function test_backup_and_restore_round_trip(): void
    {
        $ticket = $this->seedData();
        $path = $this->backups()->create();

        $manifest = $this->backups()->verify($path);
        $this->assertSame('sqlite', $manifest['driver']);
        $this->assertSame(1, $manifest['tables']['tickets']);
        $this->assertArrayNotHasKey('sessions', $manifest['tables']);
        $this->assertSame(1, $manifest['files']);
        $this->assertFalse($manifest['env']);

        // Change everything after the backup.
        $ticket->delete();
        User::factory()->create(['email' => 'intruder@example.com']);
        app(Settings::class)->set('app_name', 'After');
        Storage::disk('local')->delete('attachments/2026/photo.jpg');
        Storage::disk('local')->put('stray.txt', 'should disappear');

        $result = $this->backups()->restore($path);

        $restored = Ticket::with('articles.attachments')->where('number', '20261020-0001')->firstOrFail();
        $this->assertSame("Ünïcödé body\nline 2", $restored->articles->first()->body_text);
        $this->assertSame(TicketState::Open, $restored->state());
        $this->assertDatabaseMissing('users', ['email' => 'intruder@example.com']);
        $this->assertSame('Before', app(Settings::class)->get('app_name'));
        $this->assertSame('imap-secret', MailAccount::first()->credential('password'));
        $this->assertSame("\xFF\xD8\xFF binary", Storage::disk('local')->get('attachments/2026/photo.jpg'));
        Storage::disk('local')->assertMissing('stray.txt');
        $this->assertFalse(app()->maintenanceMode()->active());

        // The safety backup holds the state from just before the restore.
        $this->assertStringContainsString('pre-restore-', basename($result['safety']));
        $this->assertSame(0, $this->backups()->manifest($result['safety'])['tables']['tickets']);

        // The restored database still works for new data.
        $this->assertSame(1, DB::table('migrations')->where('migration', 'like', '%add_variables_to_themes')->count());
        Ticket::create(['number' => 'X-1', 'subject' => 'new', 'status_id' => TicketStatus::first()->id, 'queue_id' => Queue::first()->id]);
    }

    public function test_damaged_or_foreign_archives_are_refused(): void
    {
        $this->seedData();
        $path = $this->backups()->create();

        $broken = $this->tampered($path, ['database/tickets.jsonl' => '{"id":1}'], fixChecksums: false);
        $this->assertThrowsMessage(fn () => $this->backups()->verify($broken), 'does not match its checksum');

        $slip = $this->tampered($path, ['files/../../evil.php' => '<?php echo 1;']);
        $this->assertThrowsMessage(fn () => $this->backups()->verify($slip), 'Unexpected entry');

        $extra = $this->tampered($path, ['files/added.txt' => 'x'], fixChecksums: false);
        $this->assertThrowsMessage(fn () => $this->backups()->verify($extra), 'Unexpected entry');

        $other = $this->backupDir.'/other.zip';
        $zip = new ZipArchive;
        $zip->open($other, ZipArchive::CREATE);
        $zip->addFromString('readme.txt', 'hello');
        $zip->close();
        $this->assertThrowsMessage(fn () => $this->backups()->verify($other), 'not a backup of this ticket system');

        file_put_contents($this->backupDir.'/junk.zip', 'not a zip');
        $this->assertThrowsMessage(fn () => $this->backups()->verify($this->backupDir.'/junk.zip'), 'not a readable zip');

        $this->assertThrowsMessage(fn () => $this->backups()->path('../.env'), 'Backup not found');
    }

    public function test_compatibility_checks(): void
    {
        $path = $this->backups()->create();

        $newer = $this->tampered($path, [], manifest: fn ($m) => ['migrations' => [...$m['migrations'], '2099_01_01_000000_future']] + $m);
        $this->assertThrowsMessage(fn () => $this->backups()->check($newer), 'newer version');

        $mysql = $this->tampered($path, [], manifest: fn ($m) => ['driver' => 'mysql'] + $m);
        $this->assertThrowsMessage(fn () => $this->backups()->check($mysql), 'mysql database');

        $otherKey = $this->tampered($path, [], manifest: fn ($m) => ['key_fingerprint' => 'abcdef'] + $m);
        $this->assertThrowsMessage(fn () => $this->backups()->check($otherKey), 'different APP_KEY');
        $this->backups()->check($otherKey, ignoreKey: true);

        $this->assertThrowsMessage(fn () => $this->backups()->check($path, 'whatever-passphrase', withEnv: true), 'does not contain the .env');
    }

    public function test_env_is_only_included_encrypted_and_can_be_restored(): void
    {
        $envPath = config('ticket.env_path');
        file_put_contents($envPath, "APP_NAME=Old\nAPP_KEY=base64:SECRETKEYVALUE1234567890abcdefghijklmnopqrstu=\n");
        $this->beforeApplicationDestroyed(fn () => @unlink($envPath) | @unlink($envPath.'.before-restore'));

        $path = $this->backups()->create('correct horse battery');
        $this->assertTrue($this->backups()->manifest($path)['env']);
        $this->assertStringNotContainsString('SECRETKEYVALUE', (string) file_get_contents($path));

        $this->assertThrowsMessage(fn () => $this->backups()->check($path, 'wrong passphrase!!', withEnv: true), 'Wrong passphrase');
        $this->assertThrowsMessage(fn () => $this->backups()->create('short'), 'at least 12');

        file_put_contents($envPath, "APP_NAME=Changed\n");
        $this->backups()->restore($path, 'correct horse battery', withEnv: true, safety: false);

        $this->assertStringContainsString('APP_KEY=base64:SECRETKEYVALUE', file_get_contents($envPath));
        $this->assertSame("APP_NAME=Changed\n", file_get_contents($envPath.'.before-restore'));
    }

    public function test_a_failing_restore_rolls_back_to_the_safety_backup(): void
    {
        $this->seedData();
        $path = $this->backups()->create();

        $broken = $this->tampered($path, ['database/tickets.jsonl' => "{\"id\":1,\"no_such_column\":1}\n"]);
        Ticket::query()->update(['subject' => 'Current state']);

        $this->assertThrowsMessage(fn () => $this->backups()->restore($broken), 'rolled back');

        $this->assertSame('Current state', Ticket::first()->subject);
        $this->assertFalse(app()->maintenanceMode()->active());
        Storage::disk('local')->assertExists('attachments/2026/photo.jpg');
    }

    public function test_prune_keeps_the_newest(): void
    {
        $this->backups()->dir();
        foreach (['a', 'b', 'c', 'd'] as $i => $name) {
            touch($file = "{$this->backupDir}/backup-{$name}.zip");
            touch($file, time() - 100 + $i);
        }

        $deleted = $this->backups()->prune(2);

        $this->assertEqualsCanonicalizing(['backup-a.zip', 'backup-b.zip'], $deleted);
        $this->assertSame(['backup-d.zip', 'backup-c.zip'], array_column($this->backups()->list(), 'name'));
    }

    private function assertThrowsMessage(callable $callback, string $fragment): void
    {
        try {
            $callback();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($fragment, $e->getMessage());

            return;
        }

        $this->fail("Expected an exception containing \"{$fragment}\".");
    }
}
