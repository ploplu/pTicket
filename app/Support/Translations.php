<?php

namespace App\Support;

use App\Models\Translation;
use App\Models\User;
use App\Models\WebRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Languages of the public portal and the texts translated in
 * Administration → Languages.
 *
 * English is the source: the language files in lang/en hold every text, and
 * a text that is not translated shows in English. Only customer-facing texts
 * are translatable (GROUPS, plus queue and status names); the staff side
 * stays in English.
 */
class Translations
{
    public const SOURCE = 'en';

    /** Language-file groups shown to customers and visitors. */
    public const GROUPS = ['landing', 'portal', 'account'];

    /** Translated content (queue names, …), stored as group "content". */
    public const CONTENT = 'content';

    public function __construct(private readonly Settings $settings) {}

    /**
     * Enabled portal languages, code => name, English first.
     *
     * @return array<string, string>
     */
    public function locales(): array
    {
        $locales = [self::SOURCE => 'English'];

        foreach ((array) $this->settings->get('portal_locales', []) as $code => $name) {
            if (self::validCode((string) $code)) {
                $locales[(string) $code] = (string) $name;
            }
        }

        return $locales;
    }

    public function defaultLocale(): string
    {
        $default = (string) $this->settings->get('portal_default_locale', self::SOURCE);

        return array_key_exists($default, $this->locales()) ? $default : self::SOURCE;
    }

    public function enabled(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, $this->locales());
    }

    public static function validCode(string $code): bool
    {
        return (bool) preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $code);
    }

    /**
     * Saved texts of one group in one language, as a flat key => value list.
     *
     * @return array<string, string>
     */
    public function overrides(string $locale, string $group): array
    {
        try {
            return Cache::rememberForever(self::cacheKey($locale, $group), fn () => Translation::query()
                ->where('locale', $locale)->where('group', $group)
                ->pluck('value', 'key')->all());
        } catch (Throwable) {
            return []; // Not installed yet, or the table does not exist (yet).
        }
    }

    /**
     * Stores the texts of one group; empty values are removed (back to English).
     *
     * @param  array<string, string|null>  $values  flat key => text
     */
    public function save(string $locale, string $group, array $values): void
    {
        foreach ($values as $key => $value) {
            $value = trim((string) $value);

            if ($value === '') {
                Translation::where(['locale' => $locale, 'group' => $group, 'key' => $key])->delete();
            } else {
                Translation::updateOrCreate(['locale' => $locale, 'group' => $group, 'key' => $key], ['value' => $value]);
            }
        }

        $this->forget($locale, $group);
    }

    public function forget(string $locale, string $group): void
    {
        Cache::forget(self::cacheKey($locale, $group));

        // The translator keeps loaded groups in memory: long-running processes
        // (queue workers) must not go on sending the old text.
        if (app()->resolved('translator')) {
            app('translator')->setLoaded([]);
        }
    }

    /**
     * Gives a language another code (and optionally name): moves its texts, the
     * default setting, customers' saved language and pending web requests.
     */
    public function rename(string $from, string $to, ?string $name = null): void
    {
        DB::transaction(function () use ($from, $to, $name) {
            $locales = [];
            foreach ((array) $this->settings->get('portal_locales', []) as $code => $label) {
                $locales[$code === $from ? $to : $code] = $code === $from && $name !== null ? $name : $label;
            }
            $this->settings->set('portal_locales', $locales);

            if ($this->settings->get('portal_default_locale') === $from) {
                $this->settings->set('portal_default_locale', $to);
            }

            Translation::where('locale', $from)->update(['locale' => $to]);
            User::where('locale', $from)->update(['locale' => $to]);
            WebRequest::where('locale', $from)->update(['locale' => $to]);
        });

        foreach ([...self::GROUPS, self::CONTENT] as $group) {
            $this->forget($from, $group);
            $this->forget($to, $group);
        }
    }

    /**
     * Removes every text of a language (when the language is removed).
     */
    public function deleteLocale(string $locale): void
    {
        Translation::where('locale', $locale)->delete();

        foreach ([...self::GROUPS, self::CONTENT] as $group) {
            $this->forget($locale, $group);
        }
    }

    /**
     * The English texts of a language-file group, flattened to dot keys.
     *
     * @return array<string, string>
     */
    public function source(string $group): array
    {
        $file = lang_path(self::SOURCE.'/'.$group.'.php');

        return is_file($file) ? array_filter(Arr::dot(require $file), 'is_string') : [];
    }

    /**
     * A translated content field (e.g. a queue name) in the current language,
     * else the original text.
     */
    public function content(string $type, int $id, string $field, ?string $original, ?string $locale = null): ?string
    {
        $locale ??= app()->getLocale();
        $text = $this->overrides($locale, self::CONTENT)["{$type}.{$id}.{$field}"] ?? null;

        return $text !== null && $text !== '' ? $text : $original;
    }

    /**
     * Share of the texts a language has, in percent (English is always complete).
     *
     * @param  array<string, string>  $contentKeys  content key => original, for content that should be translated
     */
    public function completion(string $locale, array $contentKeys = []): int
    {
        if ($locale === self::SOURCE) {
            return 100;
        }

        $total = count($contentKeys);
        $done = count(array_intersect_key($this->overrides($locale, self::CONTENT), $contentKeys));

        foreach (self::GROUPS as $group) {
            $source = $this->source($group);
            $total += count($source);
            $done += count(array_intersect_key($this->overrides($locale, $group), $source));
        }

        return $total ? (int) floor($done / $total * 100) : 100;
    }

    /**
     * The :placeholders a text uses, e.g. [':name', ':email'].
     *
     * @return list<string>
     */
    public static function placeholders(string $text): array
    {
        preg_match_all('/:[a-z_]+/i', $text, $m);
        $found = array_values(array_unique($m[0]));
        sort($found);

        return $found;
    }

    private static function cacheKey(string $locale, string $group): string
    {
        return "translations:{$locale}:{$group}";
    }
}
