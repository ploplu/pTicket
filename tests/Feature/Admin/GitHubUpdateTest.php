<?php

namespace Tests\Feature\Admin;

use App\Release\GitHub;
use App\Release\GitHubUpdates;
use App\Release\Release;
use App\Release\Updater;
use Illuminate\Support\Facades\Http;

class GitHubUpdateTest extends AdminTestCase
{
    use BuildsReleases;

    private const API = 'https://api.github.com/repos/owner/repo';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReleases();
        config(['ticket.release.github.repo' => 'owner/repo', 'ticket.release.github.token' => null]);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        $this->tearDownReleases();
        parent::tearDown();
    }

    /** Publishes the packages of 1.1.0 as a fake GitHub release. */
    private function fakeRelease(bool $withDelta = true, ?string $digest = null): array
    {
        $this->installFirstVersion();
        $delta = $this->nextVersion();
        $full = $this->builder()->build(null, true)['path'];

        $assets = [['id' => 11, 'name' => 'ticket-1.1.0.zip', 'size' => filesize($full), 'state' => 'uploaded',
            'digest' => 'sha256:'.($digest ?? hash_file('sha256', $full))]];
        if ($withDelta) {
            $assets[] = ['id' => 12, 'name' => 'ticket-1.0.0-to-1.1.0.zip', 'size' => filesize($delta), 'state' => 'uploaded',
                'digest' => 'sha256:'.hash_file('sha256', $delta)];
        }
        $assets[] = ['id' => 13, 'name' => 'ticket-install.php', 'size' => 10, 'state' => 'uploaded'];

        Http::fake([
            self::API.'/releases/latest' => Http::response([
                'tag_name' => 'v1.1.0', 'name' => 'pTicket 1.1.0', 'body' => "- New things\n- Fixes",
                'html_url' => 'https://github.com/owner/repo/releases/tag/v1.1.0', 'published_at' => '2026-12-01T10:00:00Z',
                'assets' => $assets,
            ]),
            self::API.'/releases/assets/11' => Http::response(file_get_contents($full)),
            self::API.'/releases/assets/12' => Http::response(file_get_contents($delta)),
        ]);

        return ['full' => $full, 'delta' => $delta];
    }

    public function test_check_finds_the_newer_release_and_prefers_the_small_package(): void
    {
        $this->fakeRelease();

        $check = app(GitHubUpdates::class)->check();

        $this->assertTrue($check['newer']);
        $this->assertSame('1.1.0', $check['version']);
        $this->assertSame('ticket-1.0.0-to-1.1.0.zip', $check['package']['name']);
        $this->assertSame('1.1.0', app(GitHubUpdates::class)->available());
        Http::assertSent(fn ($request) => $request->hasHeader('X-GitHub-Api-Version') && ! $request->hasHeader('Authorization'));
    }

    public function test_the_full_package_is_chosen_when_there_is_no_small_one_for_the_installed_version(): void
    {
        $release = ['packages' => [
            ['id' => 1, 'name' => 'ticket-1.1.0.zip', 'size' => 1, 'digest' => null, 'from' => null],
            ['id' => 2, 'name' => 'ticket-1.0.5-to-1.1.0.zip', 'size' => 1, 'digest' => null, 'from' => '1.0.5'],
        ]];

        $this->assertSame(1, GitHub::choosePackage($release, '1.0.0')['id']);
        $this->assertSame(2, GitHub::choosePackage($release, '1.0.5')['id']);
        $this->assertNull(GitHub::choosePackage(['packages' => []], '1.0.0'));
    }

    public function test_download_puts_the_package_into_the_update_folder_and_checks_it(): void
    {
        $this->fakeRelease();

        $state = app(GitHubUpdates::class)->download();

        $this->assertSame('ready', $state['status'], implode(' ', $state['problems'] ?? []));
        $this->assertSame('ticket-1.0.0-to-1.1.0.zip', $state['package']);
        $this->assertSame('1.1.0', $state['info']['version']);
        $this->assertFileDoesNotExist(app(Updater::class)->dir().'/github-download.zip');

        app(Updater::class)->start('test');
        $state = app(Updater::class)->runAll();
        $this->assertSame('done', $state['status'], $state['error'] ?? '');
        $this->assertSame('1.1.0', Release::version());
        $this->assertNull(app(GitHubUpdates::class)->available());
    }

    public function test_a_download_that_does_not_match_its_digest_is_refused(): void
    {
        $this->fakeRelease(false, str_repeat('0', 64));

        try {
            app(GitHubUpdates::class)->download();
            $this->fail('A wrong digest was accepted.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SHA-256', $e->getMessage());
        }
        $this->assertSame([], app(Updater::class)->packages());
    }

    public function test_a_package_signed_with_another_key_is_refused(): void
    {
        $this->fakeRelease(false);
        file_put_contents("{$this->dev}/release-key.pub", base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()))."\n");

        $this->expectExceptionMessage(__('admin.updates.bad_signature'));
        app(GitHubUpdates::class)->download();
    }

    public function test_errors_are_stored_and_shown(): void
    {
        Http::fake([self::API.'/releases/latest' => Http::response(['message' => 'Not Found'], 404)]);

        $this->asAdmin()->post(route('admin.updates.github.check'))->assertSessionHasErrors('github');
        $this->assertSame(__('admin.updates.github_no_release', ['repo' => 'owner/repo']), app(GitHubUpdates::class)->lastCheck()['error']);
    }

    public function test_the_admin_pages_offer_the_new_version(): void
    {
        $this->fakeRelease();
        $admin = $this->asAdmin();

        $admin->post(route('admin.updates.github.check'))->assertRedirect(route('admin.updates.index'));
        $admin->get(route('admin.updates.index'))
            ->assertOk()
            ->assertSee(__('admin.updates.github_available', ['version' => '1.1.0']))
            ->assertSee(__('admin.updates.github_download', ['version' => '1.1.0']))
            ->assertSee('- New things');
        $admin->get(route('admin.index'))->assertSee(__('admin.overview.update_available', ['version' => '1.1.0']));

        $admin->post(route('admin.updates.github.download'))->assertRedirect(route('admin.updates.index'));
        $admin->get(route('admin.updates.index'))->assertSee(__('admin.updates.ready_title', ['version' => '1.1.0']));
    }

    public function test_git_checkouts_are_not_updated_with_packages(): void
    {
        $this->fakeRelease();
        mkdir("{$this->host}/.git");

        $this->asAdmin()->get(route('admin.updates.index'))->assertSee(__('admin.updates.github_git'));
        $this->expectExceptionMessage(__('admin.updates.github_git_checkout'));
        app(GitHubUpdates::class)->download();
    }

    public function test_the_command_reports_an_available_update(): void
    {
        $this->fakeRelease();

        $this->artisan('ticket:update --check')
            ->expectsOutputToContain('Version 1.1.0 is available')
            ->assertExitCode(10);
    }

    public function test_the_one_file_installer_matches_this_release(): void
    {
        $installer = (string) file_get_contents(base_path('installer/ticket-install.php'));

        preg_match("/const TICKET_PUBLIC_KEY = '([^']+)'/", $installer, $key);
        $this->assertSame(trim((string) file_get_contents(base_path('release-key.pub'))), $key[1] ?? null);

        preg_match('/const TICKET_INCLUDE = \[(.*?)\];/s', $installer, $list);
        preg_match_all("/'([^']+)'/", $list[1] ?? '', $entries);
        $this->assertSame(Release::INCLUDE, $entries[1]);
        preg_match("/const TICKET_REPO = '([^']+)'/", $installer, $repo);
        $this->assertStringContainsString("env('TICKET_GITHUB_REPO', '{$repo[1]}')", (string) file_get_contents(config_path('ticket.php')));
    }
}
