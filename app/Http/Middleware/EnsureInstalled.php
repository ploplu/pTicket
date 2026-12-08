<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends every request to the installer until setup has completed.
 * Global middleware (runs before routing), so it matches on paths.
 */
class EnsureInstalled
{
    private const ALLOWED = ['install', 'install/*', 'branding/*', 'theme.css', 'css/*', 'js/*', 'images/*', 'up'];

    public function __construct(private readonly Installer $installer) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->installer->isInstalled() && ! $request->is(...self::ALLOWED)) {
            return redirect('/install');
        }

        return $next($request);
    }
}
