<?php

namespace Tests\Feature\Install;

use App\Enums\UserType;
use App\Models\Theme;
use App\Models\TicketStatus;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    private function cleanUp(): void
    {
        @unlink(config('ticket.install_lock'));
        @unlink(config('ticket.env_path'));
    }

    public function test_requests_are_redirected_to_the_installer(): void
    {
        $this->get('/')->assertRedirect(route('install.welcome'));
    }

    public function test_requirements_page_renders(): void
    {
        $this->get(route('install.welcome'))
            ->assertOk()
            ->assertSee('PHP extension: pdo');
    }

    public function test_web_installer_sets_up_the_system(): void
    {
        Storage::fake('local');

        $this->post(route('install.database.store'), ['driver' => 'sqlite', 'path' => ':memory:'])
            ->assertRedirect(route('install.site'));

        $this->post(route('install.site.store'), [
            'app_name' => 'Resolvia',
            'app_url' => 'https://helpdesk.example.com',
            'timezone' => 'Europe/Luxembourg',
            'logo' => UploadedFile::fake()->image('logo.png', 200, 60),
            'force_https' => '1',
            'production' => '1',
            'admin_name' => 'Ada Admin',
            'admin_email' => 'ada@example.com',
            'admin_password' => 'CorrectHorse42',
            'admin_password_confirmation' => 'CorrectHorse42',
        ])->assertSessionHasNoErrors()->assertRedirect(route('home'));

        $this->assertFileExists(config('ticket.install_lock'));
        $this->assertSame('Europe/Luxembourg', app(Settings::class)->get('timezone'));

        $admin = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertSame(UserType::Admin, $admin->type);
        $this->assertTrue($admin->mfa_enabled);
        $this->assertSame(['Support'], $admin->groups->pluck('name')->all());
        $this->assertSame(6, TicketStatus::count()); // 5 built-in + "Pending close"
        $this->assertSame(8, Theme::count());
        $this->assertSame('light', Theme::default()->slug);

        $settings = app(Settings::class);
        $this->assertSame('Resolvia', $settings->get('app_name'));
        Storage::disk('local')->assertExists($settings->get('logo_path'));

        $env = file_get_contents(config('ticket.env_path'));
        $this->assertStringContainsString('APP_URL=https://helpdesk.example.com', $env);
        $this->assertStringContainsString('TICKET_FORCE_HTTPS=true', $env);
        $this->assertStringContainsString('APP_DEBUG=false', $env);
    }

    public function test_installer_rejects_weak_admin_passwords(): void
    {
        $this->post(route('install.database.store'), ['driver' => 'sqlite', 'path' => ':memory:']);

        $this->post(route('install.site.store'), [
            'app_name' => 'Helpdesk',
            'app_url' => 'https://helpdesk.example.com',
            'admin_name' => 'Ada',
            'admin_email' => 'ada@example.com',
            'admin_password' => 'short',
            'admin_password_confirmation' => 'short',
        ])->assertSessionHasErrors('admin_password');

        $this->assertFileDoesNotExist(config('ticket.install_lock'));
    }

    public function test_site_step_requires_the_database_step_first(): void
    {
        $this->get(route('install.site'))->assertRedirect(route('install.database'));
    }

    public function test_installer_is_hidden_once_installed(): void
    {
        $this->artisan('migrate');
        file_put_contents(config('ticket.install_lock'), '{}');

        $this->get(route('install.welcome'))->assertNotFound();
        $this->post(route('install.database.store'), ['driver' => 'sqlite'])->assertNotFound();
    }

    public function test_env_is_written_last_and_a_failure_leaves_the_system_uninstalled(): void
    {
        // A directory cannot be written as a file: the final step fails.
        config(['ticket.env_path' => storage_path('framework/testing')]);

        $this->artisan('ticket:install', [
            '--db' => 'sqlite', '--db-path' => ':memory:', '--app-name' => 'X', '--url' => 'https://x.example',
            '--admin-name' => 'A', '--admin-email' => 'a@example.com', '--admin-password' => 'CorrectHorse42', '--no-interaction' => true,
        ])->assertFailed();

        // Everything before it ran (so a dev server restart caused by .env can no longer interrupt it)...
        $this->assertDatabaseHas('users', ['email' => 'a@example.com']);
        // ...but without .env the system must not count as installed.
        $this->assertFileDoesNotExist(config('ticket.install_lock'));
    }

    public function test_cli_installer(): void
    {
        $this->artisan('ticket:install', [
            '--db' => 'sqlite',
            '--db-path' => ':memory:',
            '--app-name' => 'Ticket Tock',
            '--url' => 'https://tickets.example.com',
            '--admin-name' => 'Cli Admin',
            '--admin-email' => 'cli@example.com',
            '--admin-password' => 'CorrectHorse42',
            '--no-interaction' => true,
        ])->assertSuccessful();

        $this->assertFileExists(config('ticket.install_lock'));
        $this->assertTrue(User::where('email', 'cli@example.com')->first()->isAdmin());
        $this->assertSame('Ticket Tock', app(Settings::class)->get('app_name'));
        $this->assertSame(date_default_timezone_get(), app(Settings::class)->get('timezone'));

        $this->artisan('ticket:install', ['--no-interaction' => true])->assertFailed();
    }
}
