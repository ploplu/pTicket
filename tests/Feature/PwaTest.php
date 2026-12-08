<?php

namespace Tests\Feature;

use App\Support\Installer;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tickets\TicketTestCase;

/**
 * Installable web app: manifest, home-screen icons, head tags, service worker.
 */
class PwaTest extends TicketTestCase
{
    public function test_manifest_describes_the_app(): void
    {
        app(Settings::class)->set('app_name', 'Plop Helpdesk');

        $response = $this->get(route('branding.manifest'))->assertOk();

        $this->assertStringStartsWith('application/manifest+json', $response->headers->get('Content-Type'));
        $response->assertJson([
            'name' => 'Plop Helpdesk',
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
        ]);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $response->json('theme_color'));
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $response->json('background_color'));

        $icons = collect($response->json('icons'));
        $this->assertEqualsCanonicalizing(['192x192', '512x512'], $icons->pluck('sizes')->unique()->all());
        $this->assertEqualsCanonicalizing(['any', 'maskable'], $icons->pluck('purpose')->unique()->all());
    }

    public function test_default_icons_are_square_pngs(): void
    {
        foreach ([180, 192, 512] as $size) {
            foreach ([false, true] as $maskable) {
                $response = $this->get(route('branding.icon', ['size' => $size, 'maskable' => $maskable ? 1 : null]))->assertOk();
                $this->assertSame('image/png', $response->headers->get('Content-Type'));
                [$w, $h, $type] = getimagesize($response->getFile()->getPathname());
                $this->assertSame([$size, $size, IMAGETYPE_PNG], [$w, $h, $type]);
            }
        }
    }

    public function test_unknown_icon_size_is_not_found(): void
    {
        $this->get('/branding/icon-64.png')->assertNotFound();
        $this->get('/branding/icon-5000.png')->assertNotFound();
    }

    public function test_icons_follow_an_uploaded_logo(): void
    {
        $before = app(Settings::class)->get('logo_version', 0);
        $oldPath = $this->get(route('branding.icon', ['size' => 192]))->getFile()->getPathname();

        app(Installer::class)->storeLogo(UploadedFile::fake()->image('logo.png', 400, 100), app(Settings::class));
        $this->assertNotSame($before, app(Settings::class)->get('logo_version'));

        $response = $this->get(route('branding.icon', ['size' => 192]))->assertOk();
        [$w, $h] = getimagesize($response->getFile()->getPathname());
        $this->assertSame([192, 192], [$w, $h]);
        $this->assertNotSame($oldPath, $response->getFile()->getPathname());

        // Icons of the old logo are dropped.
        $this->assertCount(1, Storage::disk('local')->files('app-icons'));
    }

    public function test_the_favicon_is_made_from_the_uploaded_logo(): void
    {
        // A red square logo with a white margin: the tab icon shows the red square, without the margin.
        $image = imagecreatetruecolor(300, 300);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 50, 50, 249, 249, imagecolorallocate($image, 200, 0, 0));
        $file = tempnam(sys_get_temp_dir(), 'logo').'.png';
        imagepng($image, $file);
        app(Installer::class)->storeLogo(new UploadedFile($file, 'logo.png', 'image/png', null, true), app(Settings::class));

        $page = $this->get(route('login'))->assertOk();
        $page->assertSee('rel="icon" type="image/png" sizes="32x32" href="'.app(\App\Support\Branding::class)->faviconUrl(32).'"', false);

        foreach ([32, 192] as $size) {
            $response = $this->get(route('branding.favicon', ['size' => $size]))->assertOk();
            $this->assertSame('image/png', $response->headers->get('Content-Type'));
            $icon = imagecreatefrompng($response->getFile()->getPathname());
            $this->assertSame([$size, $size], [imagesx($icon), imagesy($icon)]);
            // The corner is red: the white margin was cut away.
            $corner = imagecolorat($icon, intdiv($size, 8), intdiv($size, 8)); // near the corner, past the soft edge
            $this->assertGreaterThan(180, ($corner >> 16) & 0xff);
            $this->assertLessThan(40, ($corner >> 8) & 0xff);
        }

        // Browsers ask for /favicon.ico by themselves: the same icon, as PNG.
        $ico = $this->get('/favicon.ico')->assertOk();
        $this->assertSame('image/png', $ico->headers->get('Content-Type'));
        $this->assertSame([48, 48], array_slice(getimagesize($ico->getFile()->getPathname()), 0, 2));
        $this->assertFileDoesNotExist(public_path('favicon.ico'), 'a static file would hide the logo icon');

        $this->get('/branding/favicon-64.png')->assertNotFound();
        @unlink($file);
    }

    public function test_the_default_favicon_is_transparent_around_the_built_in_logo(): void
    {
        $icon = imagecreatefrompng($this->get(route('branding.favicon', ['size' => 32]))->getFile()->getPathname());

        $this->assertSame(127, (imagecolorat($icon, 0, 0) >> 24) & 0x7f, 'transparent corner');
        $this->assertSame(0x25, (imagecolorat($icon, 16, 10) >> 16) & 0xff, 'blue ticket in the middle');
    }

    public function test_pages_link_the_manifest_and_icons(): void
    {
        $this->actingAs($this->operator)->get(route('home'))
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('rel="apple-touch-icon"', false)
            ->assertSee('name="theme-color"', false)
            ->assertSee('viewport-fit=cover', false)
            ->assertSee('more-menu', false);
    }

    public function test_service_worker_and_offline_page_exist(): void
    {
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));

        // Private pages must never land in the cache: only the static files are cached.
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("request.mode === 'navigate'", $sw);
        $this->assertStringContainsString("['/css/app.css', '/js/app.js', OFFLINE]", $sw);
    }
}
