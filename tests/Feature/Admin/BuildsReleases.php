<?php

namespace Tests\Feature\Admin;

use App\Release\ReleaseBuilder;
use App\Release\Updater;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * A "dev" copy that builds packages and a "host" copy they are installed into,
 * both in a temporary folder, with their own signing key.
 */
trait BuildsReleases
{
    private string $dir;

    private string $dev;

    private string $host;

    protected function setUpReleases(): void
    {
        $this->dir = storage_path('framework/testing/updates');
        File::deleteDirectory($this->dir);
        $this->dev = "{$this->dir}/dev";
        $this->host = "{$this->dir}/host";

        $this->files($this->dev, [
            'VERSION' => "1.0.0\n",
            'composer.json' => '{"require":{"php":"^8.2"}}',
            'app/Old.php' => '<?php // old',
            'app/Same.php' => '<?php // same',
            'config/x.php' => '<?php return [1];',
            'public/css/app.css' => 'body{}',
            'public/index.php' => '<?php // front controller',
            'bootstrap/cache/config.php' => '<?php // cache, never shipped',
            'database/database.sqlite' => 'never shipped',
            'tests/ExampleTest.php' => 'never shipped',
            '.env' => 'APP_KEY=never-shipped',
        ]);

        config([
            'ticket.release.root' => $this->host,
            'ticket.release.private_key' => "{$this->dir}/keys/signing.key",
            'ticket.release.public_key' => "{$this->dev}/release-key.pub",
            'ticket.release.output' => "{$this->dir}/releases",
            'ticket.release.updates' => "{$this->dir}/inbox",
            'ticket.backup.path' => "{$this->dir}/backups",
        ]);

        $this->builder()->createKeys();
    }

    protected function tearDownReleases(): void
    {
        if (app()->isDownForMaintenance()) {
            Artisan::call('up');
        }
        File::deleteDirectory($this->dir);
    }

    /** @param array<string, string> $files */
    private function files(string $root, array $files): void
    {
        foreach ($files as $path => $content) {
            File::ensureDirectoryExists(dirname("{$root}/{$path}"));
            file_put_contents("{$root}/{$path}", $content);
        }
    }

    private function builder(): ReleaseBuilder
    {
        return new ReleaseBuilder($this->dev);
    }

    /** The host starts as a plain copy of version 1.0.0, the way it is installed today. */
    private function installFirstVersion(): void
    {
        $this->builder()->build();
        File::copyDirectory($this->dev, $this->host);
    }

    /** Copies a built package into the update folder the way an upload does. */
    private function receive(string $package): string
    {
        $copy = "{$this->dir}/upload.zip";
        copy($package, $copy);

        return app(Updater::class)->import($copy, basename($package));
    }

    private function nextVersion(): string
    {
        file_put_contents("{$this->dev}/VERSION", "1.1.0\n");
        unlink("{$this->dev}/app/Old.php");
        $this->files($this->dev, ['app/New.php' => '<?php // new', 'config/x.php' => '<?php return [2];', 'public/css/app.css' => 'body{color:red}']);

        return $this->builder()->build('1.0.0')['path'];
    }
}
