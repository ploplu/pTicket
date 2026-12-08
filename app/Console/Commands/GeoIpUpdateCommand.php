<?php

namespace App\Console\Commands;

use App\Support\JobLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use PharData;
use Throwable;

class GeoIpUpdateCommand extends Command
{
    protected $signature = 'ticket:geoip-update';

    protected $description = 'Download the MaxMind GeoLite2 country database used for country filtering';

    private const URL = 'https://download.maxmind.com/app/geoip_download';

    public function handle(): int
    {
        $licenseKey = config('ticket.geoip.license_key');

        if (! $licenseKey) {
            $this->components->error('Set MAXMIND_LICENSE_KEY in .env (free account at maxmind.com).');

            return self::FAILURE;
        }

        $target = config('ticket.geoip.database');
        $workDir = storage_path('app/geoip/tmp-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($workDir);

        try {
            $archive = "{$workDir}/GeoLite2-Country.tar.gz";

            Http::timeout(120)->sink($archive)->throw()->get(self::URL, [
                'edition_id' => 'GeoLite2-Country',
                'license_key' => $licenseKey,
                'suffix' => 'tar.gz',
            ]);

            (new PharData($archive))->decompress();
            (new PharData(substr($archive, 0, -3)))->extractTo($workDir);

            $database = collect(File::allFiles($workDir))->first(fn ($file) => $file->getFilename() === 'GeoLite2-Country.mmdb');

            if (! $database) {
                throw new \RuntimeException('GeoLite2-Country.mmdb not found in the downloaded archive.');
            }

            File::ensureDirectoryExists(dirname($target));
            File::move($database->getPathname(), $target);
        } catch (Throwable $e) {
            $this->components->error('Update failed: '.$e->getMessage());
            JobLog::channel()->error('GeoIP update failed.', ['error' => JobLog::error($e)]);

            return self::FAILURE;
        } finally {
            File::deleteDirectory($workDir);
        }

        $this->components->info("GeoIP database updated: {$target}");
        JobLog::channel()->info('GeoIP database updated.', ['size' => filesize($target)]);

        return self::SUCCESS;
    }
}
