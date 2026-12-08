<?php

namespace App\Support;

/**
 * Makes a relative DB_DATABASE path independent of the folder PHP was started in.
 *
 * Web requests start in public/, cron jobs usually in the home folder, so a path like
 * "../database/database.sqlite" only worked for the website. Relative paths are looked
 * up from the project folder first, then from public/ (where such paths were written for).
 */
class SqlitePath
{
    public static function resolve(string $path): string
    {
        if ($path === '' || $path === ':memory:' || str_contains($path, 'mode=memory') || str_starts_with($path, 'file:')
            || preg_match('#^([A-Za-z]:)?[\\\\/]#', $path)) {
            return $path; // In-memory, URI or already absolute.
        }

        $root = dirname(__DIR__, 2);
        foreach ([$root, $root.'/public'] as $base) {
            if ($found = realpath($base.'/'.$path)) {
                return $found;
            }
        }

        // Not created yet (installer): relative to the project folder.
        return $root.'/'.$path;
    }
}
