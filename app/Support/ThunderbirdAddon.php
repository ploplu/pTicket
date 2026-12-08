<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * Packages resources/thunderbird-addon/ into an .xpi for this site: the server address
 * and the auto-update URL are baked in, so agents only paste their API key.
 * The package is rebuilt whenever a source file is newer than it.
 */
class ThunderbirdAddon
{
    private const DIR = 'thunderbird';

    public function sourceDir(): string
    {
        return resource_path('thunderbird-addon');
    }

    public function available(): bool
    {
        return is_file($this->sourceDir().'/manifest.json');
    }

    /** Version of the bundled add-on, or null when its sources are missing. */
    public function version(): ?string
    {
        return $this->available()
            ? (json_decode((string) file_get_contents($this->sourceDir().'/manifest.json'), true)['version'] ?? null)
            : null;
    }

    /**
     * @return array{version: string, id: string, min_version: string, sha256: string, path: string}
     */
    public function package(): array
    {
        $meta = $this->meta();

        if (! $meta || ! Storage::disk('local')->exists($meta['path']) || $this->sourceChangedSince($meta['built_at'] ?? 0) || ($meta['server'] ?? '') !== $this->server()) {
            $meta = $this->build();
        }

        return $meta;
    }

    /**
     * @return array{version: string, id: string, min_version: string, sha256: string, path: string}
     */
    public function build(): array
    {
        if (! $this->available()) {
            throw new RuntimeException('The add-on sources (resources/thunderbird-addon/) are missing.');
        }

        $manifest = json_decode((string) file_get_contents($this->sourceDir().'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $manifest['browser_specific_settings']['gecko']['update_url'] = $this->server().'/thunderbird/updates.json';
        $version = (string) $manifest['version'];

        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIR);
        $path = self::DIR."/helpdesk-{$version}.xpi";
        $tmp = $disk->path($path.'.tmp');

        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write {$tmp}.");
        }

        foreach (File::allFiles($this->sourceDir()) as $file) {
            // Forward slashes: Thunderbird refuses archives with backslash paths.
            $name = str_replace('\\', '/', $file->getRelativePathname());
            if (in_array($name, ['manifest.json', 'config.json'], true) || str_starts_with($name, '.')) {
                continue;
            }
            $zip->addFile($file->getPathname(), $name);
        }

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $zip->addFromString('config.json', json_encode(['server' => $this->server()], JSON_UNESCAPED_SLASHES));
        $zip->close();

        // Older packages are replaced; Thunderbird only ever fetches the current one.
        foreach ($disk->files(self::DIR) as $old) {
            if (str_ends_with($old, '.xpi') && $old !== $path) {
                $disk->delete($old);
            }
        }
        rename($tmp, $disk->path($path));

        $meta = [
            'version' => $version,
            'id' => (string) $manifest['browser_specific_settings']['gecko']['id'],
            'min_version' => (string) ($manifest['browser_specific_settings']['gecko']['strict_min_version'] ?? '128.0'),
            'sha256' => hash_file('sha256', $disk->path($path)),
            'path' => $path,
            'server' => $this->server(),
            'built_at' => time(),
        ];
        $disk->put(self::DIR.'/meta.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $meta;
    }

    /**
     * Thunderbird's update manifest for the current package.
     *
     * @return array<string, mixed>
     */
    public function updateManifest(): array
    {
        $meta = $this->package();

        return ['addons' => [$meta['id'] => ['updates' => [[
            'version' => $meta['version'],
            'update_link' => $this->server()."/thunderbird/helpdesk-{$meta['version']}.xpi",
            'update_hash' => 'sha256:'.$meta['sha256'],
            'applications' => ['gecko' => ['strict_min_version' => $meta['min_version']]],
        ]]]]];
    }

    private function server(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** @return array<string, mixed>|null */
    private function meta(): ?array
    {
        $disk = Storage::disk('local');
        $json = $disk->exists(self::DIR.'/meta.json') ? json_decode((string) $disk->get(self::DIR.'/meta.json'), true) : null;

        return is_array($json) ? $json : null;
    }

    private function sourceChangedSince(int $time): bool
    {
        foreach (File::allFiles($this->sourceDir()) as $file) {
            if ($file->getMTime() > $time) {
                return true;
            }
        }

        return false;
    }
}
