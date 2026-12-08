<?php

namespace App\Support;

use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * Loads the language files as usual and lays the texts edited in
 * Administration → Languages over them. Only customer-facing groups
 * (Translations::GROUPS) can be overridden.
 *
 * Keys missing in a language still fall back to English one by one: the
 * translator tries the fallback locale for every key it cannot find.
 */
class DatabaseTranslationLoader implements Loader
{
    public function __construct(private readonly Loader $files) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        if (($namespace === null || $namespace === '*') && in_array($group, Translations::GROUPS, true)) {
            foreach (app(Translations::class)->overrides($locale, $group) as $key => $value) {
                Arr::set($lines, $key, $value);
            }
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }
}
