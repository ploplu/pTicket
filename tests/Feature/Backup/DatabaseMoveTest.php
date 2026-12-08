<?php

namespace Tests\Feature\Backup;

use App\Backup\DatabaseTransfer;
use App\Models\Theme;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class DatabaseMoveTest extends BackupTestCase
{
    private string $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->target = storage_path('framework/testing/target-'.uniqid().'.sqlite');
        $env = config('ticket.env_path');
        file_put_contents($env, "APP_NAME=Test\nDB_CONNECTION=sqlite\nDB_DATABASE=old.sqlite\n");

        $this->beforeApplicationDestroyed(function () use ($env) {
            DB::purge(DatabaseTransfer::CONNECTION);
            foreach ([$this->target, $env, $env.'.before-database-move'] as $file) {
                @unlink($file);
            }
        });
    }

    private function targetPdo(): PDO
    {
        return new PDO('sqlite:'.$this->target);
    }

    private function rows(PDO $pdo, string $table): int
    {
        return (int) $pdo->query("select count(*) from \"{$table}\"")->fetchColumn();
    }

    private function wizard(array $move = [], array $target = []): \Illuminate\Testing\TestResponse
    {
        $this->actingAs($this->admin)
            ->post(route('admin.database.check'), $target + ['driver' => 'sqlite', 'path' => $this->target])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.database.review'));

        return $this->post(route('admin.database.move'), $move + ['confirm' => 'MOVE', 'password' => 'CorrectHorse42']);
    }

    public function test_wizard_moves_everything_and_switches_env(): void
    {
        User::factory()->operator()->count(3)->create();
        app(Settings::class)->set('app_name', 'Moved Desk');

        $this->actingAs($this->admin)
            ->post(route('admin.database.check'), ['driver' => 'sqlite', 'path' => $this->target])
            ->assertRedirect(route('admin.database.review'));
        $this->get(route('admin.database.review'))->assertOk()->assertSee(__('admin.database.target_empty'));

        $this->post(route('admin.database.move'), ['confirm' => 'MOVE', 'password' => 'CorrectHorse42'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status');
        $this->assertGuest();

        $pdo = $this->targetPdo();
        $this->assertSame(User::count(), $this->rows($pdo, 'users'));
        // Rows the migrations seed are replaced, not duplicated.
        $this->assertSame(Theme::count(), $this->rows($pdo, 'themes'));
        $this->assertSame(DB::table('migrations')->count(), $this->rows($pdo, 'migrations'));
        $this->assertSame('"Moved Desk"', $pdo->query("select value from settings where key = 'app_name'")->fetchColumn());
        $this->assertSame(0, $this->rows($pdo, 'sessions'));

        $env = file_get_contents(config('ticket.env_path'));
        $this->assertStringContainsString('DB_DATABASE='.$this->target, str_replace('"', '', stripslashes($env)));
        $this->assertStringContainsString('APP_NAME=Test', $env);
        $this->assertStringContainsString('DB_DATABASE=old.sqlite', file_get_contents(config('ticket.env_path').'.before-database-move'));

        $this->assertFalse(app()->maintenanceMode()->active());
    }

    public function test_confirmation_and_password_are_required(): void
    {
        $this->wizard(['confirm' => 'move'])->assertSessionHasErrors('confirm');
        $this->post(route('admin.database.move'), ['confirm' => 'MOVE', 'password' => 'wrong'])->assertSessionHasErrors('move');

        $this->assertSame(0, $this->rows($this->targetPdo(), 'sqlite_master'));
        $this->assertStringContainsString('DB_DATABASE=old.sqlite', file_get_contents(config('ticket.env_path')));
        $this->assertAuthenticated();
    }

    public function test_a_target_with_tables_is_only_replaced_when_confirmed(): void
    {
        $this->targetPdo()->exec('create table leftovers (id integer)');

        $this->wizard()->assertSessionHasErrors('move');
        $this->assertStringContainsString('DB_DATABASE=old.sqlite', file_get_contents(config('ticket.env_path')));
        $this->get(route('admin.database.review'))->assertSee(__('admin.database.target_has_tables', ['count' => 1]));

        $this->post(route('admin.database.move'), ['confirm' => 'MOVE', 'password' => 'CorrectHorse42', 'replace' => '1'])
            ->assertRedirect(route('login'));

        $tables = $this->targetPdo()->query("select name from sqlite_master where type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertNotContains('leftovers', $tables);
        $this->assertContains('tickets', $tables);
    }

    public function test_the_database_in_use_is_refused_as_target(): void
    {
        // Run on a file database and point the target at the same file through another spelling.
        touch($this->target);
        config(['database.connections.file' => ['driver' => 'sqlite', 'database' => $this->target, 'prefix' => '', 'foreign_key_constraints' => true]]);
        DB::setDefaultConnection('file');

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage(__('admin.database.same_database'));

            app(DatabaseTransfer::class)->inspect(['driver' => 'sqlite', 'path' => dirname($this->target).'/./'.basename($this->target)]);
        } finally {
            DB::purge('file');
            DB::setDefaultConnection('sqlite');
        }
    }

    public function test_pending_migrations_block_the_move_and_are_listed(): void
    {
        $last = DB::table('migrations')->orderByDesc('id')->first();
        DB::table('migrations')->where('id', $last->id)->delete();

        $this->actingAs($this->admin)->get(route('admin.database.index'))
            ->assertOk()
            ->assertSee($last->migration)
            ->assertSee(__('admin.database.run_migrations'));

        $this->wizard()->assertSessionHasErrors('move');
        $this->assertSame(0, $this->rows($this->targetPdo(), 'sqlite_master'));

        // Put it back, so the rollback after the test also removes that migration's tables.
        DB::table('migrations')->insert((array) $last);
    }

    public function test_unreachable_mysql_target_is_reported(): void
    {
        $this->actingAs($this->admin)->post(route('admin.database.check'), [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'helpdesk', 'username' => 'nobody', 'db_password' => 'x',
        ])->assertSessionHasErrors('target')->assertRedirect();

        $this->get(route('admin.database.review'))->assertRedirect(route('admin.database.index'));
    }

    public function test_operators_cannot_use_the_wizard(): void
    {
        $operator = User::factory()->operator()->create(['mfa_enabled' => false]);

        $this->actingAs($operator)->get(route('admin.database.index'))->assertForbidden();
        $this->actingAs($operator)->post(route('admin.database.check'), ['driver' => 'sqlite', 'path' => $this->target])->assertForbidden();
    }

    public function test_cli_command(): void
    {
        $this->artisan('ticket:db-move', ['driver' => 'sqlite', '--path' => $this->target, '--force' => true])
            ->assertSuccessful();

        $this->assertSame(User::count(), $this->rows($this->targetPdo(), 'users'));

        // A second run finds the tables and wants --replace.
        $this->artisan('ticket:db-move', ['driver' => 'sqlite', '--path' => $this->target, '--force' => true])
            ->assertFailed();
    }
}
