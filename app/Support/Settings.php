<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Key/value application settings stored in the `settings` table and cached
 * as a single array. Before installation it only ever returns defaults.
 */
class Settings
{
    private const CACHE_KEY = 'ticket.settings';

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function __construct(private readonly Installer $installer) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->flush();
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        if (! $this->installer->isInstalled()) {
            return [];
        }

        return $this->values = Cache::rememberForever(
            self::CACHE_KEY,
            fn () => Setting::query()->pluck('value', 'key')->all(),
        );
    }

    public function flush(): void
    {
        $this->values = null;
        Cache::forget(self::CACHE_KEY);
    }
}
