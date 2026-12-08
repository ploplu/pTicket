<?php

namespace Tests\Feature;

use App\Support\ThunderbirdAddon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tickets\TicketTestCase;
use ZipArchive;

class ThunderbirdAddonTest extends TicketTestCase
{
    public function test_the_package_has_the_site_baked_in(): void
    {
        $response = $this->get('/thunderbird/helpdesk.xpi')->assertOk();
        $this->assertSame('application/x-xpinstall', $response->headers->get('Content-Type'));

        $meta = app(ThunderbirdAddon::class)->package();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($meta['path'])));

        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $server = rtrim(config('app.url'), '/');
        $this->assertSame($server.'/thunderbird/updates.json', $manifest['browser_specific_settings']['gecko']['update_url']);
        $this->assertSame(['server' => $server], json_decode($zip->getFromName('config.json'), true));
        $this->assertNotFalse($zip->getFromName('popup/popup.js'));
        $this->assertNotFalse($zip->getFromName('_locales/en/messages.json'));

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $this->assertStringNotContainsString('\\', $zip->getNameIndex($i));
        }
        $zip->close();
    }

    public function test_update_manifest_points_to_the_current_version(): void
    {
        $meta = app(ThunderbirdAddon::class)->package();

        // The add-on id contains dots, so no dot-path assertions.
        $update = $this->getJson('/thunderbird/updates.json')->assertOk()->json()['addons'][$meta['id']]['updates'][0];
        $this->assertSame($meta['version'], $update['version']);
        $this->assertSame('sha256:'.$meta['sha256'], $update['update_hash']);
        $this->assertStringEndsWith("/thunderbird/helpdesk-{$meta['version']}.xpi", $update['update_link']);

        $this->get("/thunderbird/helpdesk-{$meta['version']}.xpi")->assertOk();
        $this->get('/thunderbird/helpdesk-0.0.1.xpi')->assertNotFound();
    }
}
