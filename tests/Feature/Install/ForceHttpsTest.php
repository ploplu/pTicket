<?php

namespace Tests\Feature\Install;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForceHttpsTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        file_put_contents(config('ticket.install_lock'), '{}');
        config(['ticket.force_https' => true]);
    }

    protected function tearDown(): void
    {
        @unlink(config('ticket.install_lock'));
        parent::tearDown();
    }

    public function test_plain_http_is_redirected_once_installed(): void
    {
        $this->get('http://localhost/some/path?x=1')
            ->assertStatus(301)
            ->assertRedirect('https://localhost/some/path?x=1');
    }

    public function test_secure_responses_send_hsts(): void
    {
        $this->get('https://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_http_is_allowed_while_not_installed(): void
    {
        unlink(config('ticket.install_lock'));

        $this->get('http://localhost/')->assertRedirect(route('install.welcome'));
    }
}
