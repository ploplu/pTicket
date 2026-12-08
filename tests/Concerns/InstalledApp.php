<?php

namespace Tests\Concerns;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Boots the application as an installed system with seeded base data.
 */
trait InstalledApp
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    protected function setUpInstalledApp(): void
    {
        file_put_contents(config('ticket.install_lock'), '{}');
        $this->beforeApplicationDestroyed(fn () => @unlink(config('ticket.install_lock')));

        // Forms are posted without a browser: the captcha is off unless a test switches it on (CaptchaTest).
        app(\App\Support\Settings::class)->set('captcha_forms', []);
    }
}
