<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After installation only TLS is accepted: plain HTTP is redirected and
 * secure responses carry an HSTS header. During setup HTTP is still allowed
 * so the installer can run before a certificate is in place.
 */
class ForceHttps
{
    public function __construct(private readonly Installer $installer) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('ticket.force_https') || ! $this->installer->isInstalled()) {
            return $next($request);
        }

        if (! $request->secure()) {
            return redirect()->secure($request->getRequestUri(), 301);
        }

        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', 'max-age='.config('ticket.hsts_max_age').'; includeSubDomains');

        return $response;
    }
}
