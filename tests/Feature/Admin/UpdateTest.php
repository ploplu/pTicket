<?php

namespace Tests\Feature\Admin;

use App\Backup\BackupManager;
use App\Release\Release;
use App\Release\ReleaseBuilder;
use App\Release\Updater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class UpdateTest extends AdminTestCase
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

    public function test_the_release_top_level_list_never_changes(): void
    {
        // Installed versions refuse packages with paths outside their own copy of this list.
        $this->assertSame([
            'app', 'bootstrap', 'config', 'database', 'docs', 'lang', 'public', 'resources', 'routes', 'setup', 'vendor',
            '.env.example', 'artisan', 'CHANGELOG.md', 'composer.json', 'composer.lock', 'README.md', 'release-key.pub', 'VERSION',
        ], Release::INCLUDE);
        $this->assertTrue(Release::safePath('resources/thunderbird-addon/manifest.json'));
    }

    public function test_packages_contain_only_release_files_and_updates_only_the_changes(): void
    {
        $full = $this->builder()->build();
        $zip = new ZipArchive;
        $zip->open($full['path']);
        $manifest = json_decode($zip->getFromName('release.json'), true);
        $zip->close();

        $this->assertSame('1.0.0', $manifest['version']);
        $this->assertSame('8.2', $manifest['php']);
        $this->assertSame(['VERSION', 'app/Old.php', 'app/Same.php', 'composer.json', 'config/x.php', 'public/css/app.css', 'public/index.php', 'release-key.pub'], array_keys($manifest['files']));
        $this->assertTrue(Release::verify(file_get_contents("zip://{$full['path']}#release.json"), file_get_contents("zip://{$full['path']}#release.sig"), Release::publicKey()));

        File::copyDirectory($this->dev, $this->host);
        $path = $this->nextVersion();
        $zip->open($path);
        $manifest = json_decode($zip->getFromName('release.json'), true);
        $zip->close();

        $this->assertSame('1.0.0', $manifest['from']);
        $this->assertSame(['VERSION', 'app/New.php', 'config/x.php', 'public/css/app.css'], $manifest['included']);
        $this->assertSame(['app/Old.php'], $manifest['deleted']);
        $this->assertStringEndsWith('ticket-1.0.0-to-1.1.0.zip', $path);

        // A released version cannot silently be rebuilt with other files.
        file_put_contents("{$this->dev}/app/New.php", '<?php // changed again');
        $this->expectExceptionMessage('already released');
        $this->builder()->build();
    }

    public function test_update_packages_always_carry_the_whole_composer_autoloader(): void
    {
        // An installation built on another machine has other autoloader files than the
        // previous release: shipping only the changed half of them broke every request.
        $this->files($this->dev, [
            'vendor/autoload.php' => '<?php // loader',
            'vendor/composer/autoload_real.php' => '<?php // real, id A',
            'vendor/composer/autoload_static.php' => '<?php // static, id A',
            'vendor/acme/lib/Lib.php' => '<?php // a library',
        ]);
        $this->builder()->build();

        $this->files($this->dev, ['VERSION' => "1.1.0\n", 'vendor/composer/autoload_static.php' => '<?php // static, id A, one class more']);
        $path = $this->builder()->build('1.0.0')['path'];
        $manifest = json_decode((string) file_get_contents("zip://{$path}#release.json"), true);

        $this->assertSame(['VERSION', 'vendor/autoload.php', 'vendor/composer/autoload_real.php', 'vendor/composer/autoload_static.php'], $manifest['included']);
        $this->assertNotFalse(file_get_contents("zip://{$path}#files/vendor/composer/autoload_real.php"));
    }

    public function test_an_update_replaces_adds_and_deletes_files_after_a_backup(): void
    {
        $this->installFirstVersion();
        $updater = app(Updater::class);

        $state = $updater->prepare($this->receive($this->nextVersion()));
        $this->assertSame('ready', $state['status'], implode(' ', $state['problems']));
        $this->assertSame(['version' => '1.1.0', 'from' => '1.0.0', 'installed' => '1.0.0', 'files' => 4, 'deleted' => 1], array_intersect_key($state['info'], array_flip(['version', 'from', 'installed', 'files', 'deleted'])));

        $updater->start('test');
        $seen = [];
        $state = $updater->runAll(function (string $next) use (&$seen) {
            $seen[] = $next;
            if ($next === 'apply') {
                $this->assertTrue(app()->isDownForMaintenance(), 'the site is down while the files change');
            }
        });

        $this->assertSame('done', $state['status'], $state['error'] ?? '');
        $this->assertSame(['extract', 'down', 'apply', 'migrate', 'finish'], $seen);
        $this->assertFalse(app()->isDownForMaintenance());
        $this->assertSame('1.1.0', Release::version());
        $this->assertFileDoesNotExist("{$this->host}/app/Old.php");
        $this->assertSame('<?php // new', file_get_contents("{$this->host}/app/New.php"));
        $this->assertSame('<?php return [2];', file_get_contents("{$this->host}/config/x.php"));
        $this->assertSame('<?php // same', file_get_contents("{$this->host}/app/Same.php"));
        $this->assertSame('APP_KEY=never-shipped', file_get_contents("{$this->host}/.env"));
        $this->assertFileDoesNotExist("{$this->host}/bootstrap/cache/config.php", 'caches are rebuilt');
        $this->assertFileExists("{$this->dir}/inbox/installed.json");
        $this->assertSame([], app(Updater::class)->packages(), 'the installed package is removed');
        $this->assertCount(1, app(BackupManager::class)->list());
        $this->assertStringStartsWith('pre-update-', app(BackupManager::class)->list()[0]['name']);

        // From now on the installed file list is known: a full package deletes what the new version dropped,
        // and files edited on the server are pointed out before they are replaced.
        file_put_contents("{$this->dev}/VERSION", "1.2.0\n");
        unlink("{$this->dev}/app/New.php");
        $this->files($this->dev, ['app/Same.php' => '<?php // same, new version']);
        file_put_contents("{$this->host}/app/Same.php", '<?php // patched by hand on the server');

        $state = $updater->prepare($this->receive($this->builder()->build()['path']));
        $this->assertSame('ready', $state['status']);
        $this->assertSame(1, $state['info']['deleted']);
        $this->assertSame(['app/Same.php'], $state['info']['modified']);

        $updater->start();
        $this->assertSame('done', $updater->runAll()['status']);
        $this->assertSame('1.2.0', Release::version());
        $this->assertFileDoesNotExist("{$this->host}/app/New.php");
        $this->assertSame('<?php // same, new version', file_get_contents("{$this->host}/app/Same.php"));
    }

    public function test_foreign_tampered_and_unsuitable_packages_are_refused(): void
    {
        $this->installFirstVersion();
        $updater = app(Updater::class);
        $delta = $this->nextVersion();

        // Changed after signing.
        $tampered = "{$this->dir}/tampered.zip";
        copy($delta, $tampered);
        $zip = new ZipArchive;
        $zip->open($tampered);
        $zip->addFromString('release.json', str_replace('"1.1.0"', '"1.1.1"', $zip->getFromName('release.json')));
        $zip->close();
        $this->assertRefused($tampered, __('admin.updates.bad_signature'));
        $this->asAdmin()->get(route('admin.updates.index'))->assertOk()->assertSee('cannot be installed')->assertSee(__('admin.updates.bad_signature'))->assertDontSee(__('admin.updates.start'));

        // Signed with another key.
        $other = sodium_crypto_sign_keypair();
        $json = json_encode(['app' => 'ticket', 'format' => 1, 'version' => '9.0.0', 'from' => null, 'included' => [], 'deleted' => [], 'files' => []]);
        $this->assertRefused($this->package($json, sodium_crypto_sign_secretkey($other)), __('admin.updates.bad_signature'));

        // Correctly signed, but with paths outside the release.
        foreach (['../evil.php', '.env', 'storage/app/x', 'app/../../x.php', 'bootstrap/cache/config.php'] as $path) {
            $json = json_encode(['app' => 'ticket', 'format' => 1, 'version' => '9.0.0', 'from' => null, 'included' => [$path], 'deleted' => [], 'files' => [$path => str_repeat('0', 64)]]);
            $this->assertRefused($this->package($json, $this->secret()), __('admin.updates.not_a_package'));
        }

        // An update package for another version, and one that is not newer.
        file_put_contents("{$this->host}/VERSION", "1.0.5\n");
        $state = $updater->prepare($this->receive($delta));
        $this->assertSame('invalid', $state['status']);
        $this->assertStringContainsString('updates version 1.0.0 only', $state['problems'][0]);

        file_put_contents("{$this->host}/VERSION", "1.1.0\n");
        $state = $updater->prepare($this->receive($delta));
        $this->assertStringContainsString('1.1.0 is installed already', $state['problems'][0]);

        $this->expectExceptionMessage(__('admin.updates.not_ready'));
        $updater->start();
    }

    private function assertRefused(string $package, string $message): void
    {
        $name = 'test-'.uniqid().'.zip';
        copy($package, app(Updater::class)->dir().'/'.$name);
        $state = app(Updater::class)->prepare($name);

        $this->assertSame('invalid', $state['status']);
        $this->assertSame([$message], $state['problems']);
    }

    private function secret(): string
    {
        return base64_decode(trim(file_get_contents("{$this->dir}/keys/signing.key")));
    }

    private function package(string $json, string $secret): string
    {
        $path = "{$this->dir}/handmade-".uniqid().'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('release.json', $json);
        $zip->addFromString('release.sig', Release::sign($json, $secret));
        $zip->close();

        return $path;
    }

    public function test_an_interrupted_update_can_be_rolled_back_by_hand(): void
    {
        $this->installFirstVersion();
        $updater = app(Updater::class);
        $updater->prepare($this->receive($this->nextVersion()));
        $updater->start();

        do {
            $state = $updater->run();
        } while ($state['next'] !== 'migrate');      // the files are replaced, then the browser was closed

        $this->assertSame('1.1.0', Release::version());
        $this->assertTrue(app()->isDownForMaintenance());

        $state = $updater->rollback();
        $this->assertSame('failed', $state['status']);
        $this->assertTrue($state['rolled_back']);
        $this->assertSame('1.0.0', Release::version());
        $this->assertFileExists("{$this->host}/app/Old.php");
        $this->assertFalse(app()->isDownForMaintenance());

        $this->asAdmin()->get(route('admin.updates.index'))->assertOk()
            ->assertSee('The update to 1.1.0 failed')->assertSee(__('admin.updates.rolled_back_by_hand'))->assertSee(__('admin.updates.failed_rolled_back'));
        $this->asAdmin()->get(route('admin.index'))->assertSee('An update did not finish.');
    }

    public function test_long_steps_are_split_and_the_command_line_installs_too(): void
    {
        $this->installFirstVersion();
        $package = $this->nextVersion();

        // With no time to spare each request unpacks one file and reports how far it got.
        config(['ticket.release.step_seconds' => 0]);
        $updater = app(Updater::class);
        $updater->prepare($this->receive($package));
        $updater->start();
        $updater->run();                                    // backup
        $progress = [];
        while (($state = $updater->run())['next'] === 'extract') {
            $progress[] = $state['progress'];
        }
        $this->assertSame([25, 50, 75], $progress);
        $updater->rollback();
        $updater->dismiss();

        $this->artisan('ticket:update', ['package' => $package, '--yes' => true])
            ->expectsOutputToContain('Update 1.0.0 → 1.1.0: 4 files, 1 to delete.')
            ->expectsOutputToContain('Updated to 1.1.0.')
            ->assertSuccessful();
        $this->assertSame('1.1.0', Release::version());

        $this->artisan('ticket:release', ['--keys' => true])->expectsOutputToContain('already exists')->assertFailed();
    }

    public function test_admins_install_an_update_in_the_browser(): void
    {
        $this->installFirstVersion();
        $package = $this->nextVersion();

        $this->actingAs($this->operator)->get(route('admin.updates.index'))->assertForbidden();
        $this->asAdmin()->get(route('admin.index'))->assertSee('Version 1.0.0');

        $this->asAdmin()->post(route('admin.updates.upload'), ['package' => new UploadedFile($package, 'whatever.zip', 'application/zip', null, true)])
            ->assertRedirect(route('admin.updates.index'));
        $this->asAdmin()->get(route('admin.updates.index'))->assertOk()
            ->assertSee('ticket-1.0.0-to-1.1.0.zip')
            ->assertSee('Ready to install version 1.1.0')
            ->assertSee('Update from 1.0.0');

        $this->asAdmin()->post(route('admin.updates.start'), ['password' => 'wrong'])->assertSessionHasErrors('start');
        $this->asAdmin()->post(route('admin.updates.start'), ['password' => 'password'])->assertRedirect();
        $this->asAdmin()->get(route('admin.updates.index'))->assertSee('data-update-runner', false);
        $this->asAdmin()->get(route('admin.index'))->assertSee('An update did not finish.');

        $cookie = null;
        for ($i = 0; $i < 10; $i++) {
            $request = $cookie ? $this->withCredentials()->withUnencryptedCookie('laravel_maintenance', $cookie) : $this;
            $response = $request->actingAs($this->admin)->postJson(route('admin.updates.step'))->assertOk();
            if ($response->json('next') === 'apply') {
                // The site is down for everyone else; the admin's browser got the (unencrypted) bypass cookie.
                $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === 'laravel_maintenance')?->getValue();
                $this->assertNotNull($cookie);
                $this->assertStringStartsWith('eyJ', $cookie);
                $this->flushHeaders();
                $this->defaultCookies = $this->unencryptedCookies = [];
                $this->get(route('login'))->assertStatus(503);
            }
            if ($response->json('status') !== 'running') {
                break;
            }
        }

        $this->assertSame('done', $response->json('status'));
        $this->assertNotNull($cookie);
        $this->asAdmin()->get(route('admin.updates.index'))->assertSee('Updated from 1.0.0 to 1.1.0.');
        $this->assertDatabaseHas('audit_logs', ['action' => 'update.installed']);

        $this->asAdmin()->post(route('admin.updates.dismiss'))->assertRedirect();
        $this->asAdmin()->get(route('admin.index'))->assertSee('Version 1.1.0')->assertDontSee('An update did not finish.');
    }
}
