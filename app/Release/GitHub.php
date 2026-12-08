<?php

namespace App\Release;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads published releases of the GitHub repository and downloads their
 * update packages (ticket-x.y.z.zip, ticket-a.b.c-to-x.y.z.zip).
 *
 * GitHub is only the delivery: every package is still checked against the
 * signature of release-key.pub before it is installed (Updater::import).
 */
class GitHub
{
    public const PACKAGE_PATTERN = '/^ticket-(?:(\d{1,4}\.\d{1,4}\.\d{1,4})-to-)?(\d{1,4}\.\d{1,4}\.\d{1,4})\.zip$/';

    private const API = 'https://api.github.com';

    public function __construct(
        private readonly ?string $repo = null,
        private readonly ?string $token = null,
    ) {}

    public function repo(): string
    {
        $repo = trim((string) ($this->repo ?? config('ticket.release.github.repo')));
        if (! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            throw new RuntimeException(__('admin.updates.github_bad_repo', ['repo' => $repo]));
        }

        return $repo;
    }

    /**
     * The newest published release (drafts and pre-releases are skipped by GitHub).
     *
     * @return array{version: string, tag: string, name: string, notes: string, url: string, published_at: ?string,
     *     packages: list<array{id: int, name: string, size: int, digest: ?string, from: ?string}>}
     */
    public function latest(): array
    {
        $release = $this->json('/releases/latest');
        $tag = (string) ($release['tag_name'] ?? '');
        $version = ltrim($tag, 'vV');

        if (! Release::validVersion($version)) {
            throw new RuntimeException(__('admin.updates.github_bad_tag', ['tag' => $tag]));
        }

        $packages = [];
        foreach ((array) ($release['assets'] ?? []) as $asset) {
            $name = (string) ($asset['name'] ?? '');
            if (preg_match(self::PACKAGE_PATTERN, $name, $m) && $m[2] === $version && ($asset['state'] ?? 'uploaded') === 'uploaded') {
                $packages[] = [
                    'id' => (int) ($asset['id'] ?? 0),
                    'name' => $name,
                    'size' => (int) ($asset['size'] ?? 0),
                    'digest' => preg_match('/^sha256:([0-9a-f]{64})$/', (string) ($asset['digest'] ?? ''), $d) ? $d[1] : null,
                    'from' => $m[1] !== '' ? $m[1] : null,
                ];
            }
        }

        return [
            'version' => $version,
            'tag' => $tag,
            'name' => (string) ($release['name'] ?? $tag),
            'notes' => mb_substr((string) ($release['body'] ?? ''), 0, 20000),
            'url' => (string) ($release['html_url'] ?? "https://github.com/{$this->repo()}/releases/tag/{$tag}"),
            'published_at' => $release['published_at'] ?? null,
            'packages' => $packages,
        ];
    }

    /**
     * The package for an installation of $installed: the small update package
     * from exactly that version when there is one, otherwise the full package.
     *
     * @param  array{packages: list<array<string, mixed>>}  $release
     * @return array{id: int, name: string, size: int, digest: ?string, from: ?string}|null
     */
    public static function choosePackage(array $release, string $installed): ?array
    {
        $full = null;
        foreach ($release['packages'] as $package) {
            if ($package['from'] === $installed) {
                return $package;
            }
            if ($package['from'] === null) {
                $full = $package;
            }
        }

        return $full;
    }

    /** Downloads a release asset into $target, checking GitHub's SHA-256 digest when it gives one. */
    public function download(array $package, string $target): void
    {
        $partial = "{$target}.part";
        @unlink($partial);

        try {
            $response = $this->request('application/octet-stream')
                ->timeout(600)
                ->sink($partial)
                ->get($this->url('/releases/assets/'.(int) $package['id']));
        } catch (ConnectionException $e) {
            @unlink($partial);
            throw new RuntimeException(__('admin.updates.github_unreachable', ['error' => $e->getMessage()]));
        }

        $head = is_file($partial) ? (string) file_get_contents($partial, false, null, 0, 2) : '';
        if (! $response->successful() || $head !== 'PK') {
            @unlink($partial);
            throw new RuntimeException($this->error($response, $package['name']));
        }
        if (! empty($package['digest']) && ! hash_equals((string) $package['digest'], (string) hash_file('sha256', $partial))) {
            @unlink($partial);
            throw new RuntimeException(__('admin.updates.github_digest', ['name' => $package['name']]));
        }

        @unlink($target);
        if (! @rename($partial, $target)) {
            @unlink($partial);
            throw new RuntimeException("Cannot store {$target}.");
        }
    }

    /** @return array<string, mixed> */
    private function json(string $path): array
    {
        try {
            $response = $this->request('application/vnd.github+json')->timeout(20)->get($this->url($path));
        } catch (ConnectionException $e) {
            throw new RuntimeException(__('admin.updates.github_unreachable', ['error' => $e->getMessage()]));
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new RuntimeException($this->error($response, $path));
        }

        return $data;
    }

    private function url(string $path): string
    {
        return self::API.'/repos/'.$this->repo().$path;
    }

    /**
     * Downloads are redirected to another host with a signed address; Guzzle
     * drops the Authorization header there, so the token stays with GitHub's API.
     */
    private function request(string $accept): PendingRequest
    {
        $request = Http::withHeaders([
            'Accept' => $accept,
            'User-Agent' => 'pticket-updater',
            'X-GitHub-Api-Version' => '2022-11-28',
        ])->connectTimeout(15)->withOptions([
            'allow_redirects' => ['max' => 6, 'protocols' => ['https'], 'strict' => false, 'referer' => false],
        ]);

        $token = (string) ($this->token ?? config('ticket.release.github.token'));

        return $token !== '' ? $request->withToken($token) : $request;
    }

    private function error(Response $response, string $what): string
    {
        $status = $response->status();
        $message = (string) ($response->json('message') ?? '');
        $tokenSet = (string) ($this->token ?? config('ticket.release.github.token')) !== '';

        return match (true) {
            $status === 401 => __('admin.updates.github_401'),
            $status === 404 && $what === '/releases/latest' => __('admin.updates.github_no_release', ['repo' => $this->repo()]),
            $status === 404 && ! $tokenSet => __('admin.updates.github_404', ['repo' => $this->repo()]),
            $status === 403 || $status === 429 => __('admin.updates.github_limit', ['status' => $status, 'message' => $message]),
            default => __('admin.updates.github_error', ['status' => $status, 'message' => $message !== '' ? $message : $what]),
        };
    }
}
