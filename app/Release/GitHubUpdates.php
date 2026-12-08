<?php

namespace App\Release;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Updates from the GitHub releases: looks for a newer release, remembers the
 * answer (check.json in the update folder), and downloads its package into
 * the update folder, where the Updater checks and installs it like an upload.
 *
 * A git checkout (a .git folder in the installation) is updated with
 * `php artisan ticket:update` (git pull) instead: replacing its files with a
 * package would leave the working tree full of changes.
 */
class GitHubUpdates
{
    public function __construct(
        private readonly Updater $updater,
        private readonly GitHub $github,
    ) {}

    public function repo(): string
    {
        return (string) config('ticket.release.github.repo');
    }

    public static function isGitCheckout(): bool
    {
        return file_exists(Release::root().'/.git');
    }

    /**
     * Asks GitHub for the newest release.
     *
     * @return array<string, mixed> the stored answer (see lastCheck())
     */
    public function check(): array
    {
        $installed = Release::version();

        try {
            $release = $this->github->latest();
            $package = GitHub::choosePackage($release, $installed);
            $result = [
                'checked_at' => now()->toIso8601String(),
                'installed' => $installed,
                'version' => $release['version'],
                'name' => $release['name'],
                'notes' => $release['notes'],
                'url' => $release['url'],
                'published_at' => $release['published_at'],
                'newer' => version_compare($release['version'], $installed, '>'),
                'package' => $package,
            ];
        } catch (Throwable $e) {
            $result = ['checked_at' => now()->toIso8601String(), 'installed' => $installed, 'error' => $e->getMessage()];
        }

        $this->store($result);

        return $result;
    }

    /**
     * The last answer from GitHub, or null before the first check. "newer" is
     * re-evaluated, so it is false again once that version was installed.
     *
     * @return array<string, mixed>|null
     */
    public function lastCheck(): ?array
    {
        $file = $this->file();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($data) || ! isset($data['checked_at'])) {
            return null;
        }

        if (isset($data['version'])) {
            $data['newer'] = version_compare((string) $data['version'], Release::version(), '>');
        }

        return $data;
    }

    /** The newer version that the last check found, for notices; null when there is none. */
    public function available(): ?string
    {
        $check = $this->lastCheck();

        return ($check['newer'] ?? false) ? (string) $check['version'] : null;
    }

    /**
     * Downloads the package of the newest release and checks it (signature,
     * version, PHP, permissions), like an uploaded one.
     *
     * @return array<string, mixed> the Updater state: "ready" or "invalid" with the problems
     */
    public function download(): array
    {
        if (self::isGitCheckout()) {
            throw new RuntimeException(__('admin.updates.github_git_checkout'));
        }

        $check = $this->check();
        if (isset($check['error'])) {
            throw new RuntimeException($check['error']);
        }
        if (! $check['newer']) {
            throw new RuntimeException(__('admin.updates.github_up_to_date', ['version' => $check['installed']]));
        }
        if ($check['package'] === null) {
            throw new RuntimeException(__('admin.updates.github_no_package', ['version' => $check['version']]));
        }

        $target = $this->updater->dir().'/github-download.zip';
        try {
            $this->github->download($check['package'], $target);
            $name = $this->updater->import($target, $check['package']['name']);
        } finally {
            @unlink($target);
        }

        Log::channel('admin')->info('Update downloaded from GitHub.', ['package' => $name, 'version' => $check['version']]);

        return $this->updater->prepare($name);
    }

    private function file(): string
    {
        return $this->updater->dir().'/check.json';
    }

    private function store(array $data): void
    {
        $file = $this->file();
        file_put_contents("{$file}.tmp", json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename("{$file}.tmp", $file);
    }
}
