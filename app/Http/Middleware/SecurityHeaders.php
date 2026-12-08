<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a strict Content-Security-Policy plus the usual hardening headers.
 * Inline <script>/<style> blocks must carry the per-request nonce, which is
 * available in views as $cspNonce.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(18));
        app()->instance('csp.nonce', $nonce);
        View::share('cspNonce', $nonce);

        $response = $next($request);

        // Laravel's debug error page relies on inline assets.
        $isDebugError = config('app.debug') && $response->getStatusCode() >= 500;

        // Responses may bring a stricter, purpose-built policy (mail bodies, attachments).
        if (! $isDebugError && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', self::policy());
        }

        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'DENY');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->remove('X-Powered-By');

        return $response;
    }

    /**
     * The standard page policy for this request. $overrides replaces or adds
     * directives, e.g. ['img-src' => "'self' https:"]; a page that needs a
     * looser rule sends this as its own Content-Security-Policy header.
     *
     * @param  array<string, string>  $overrides
     */
    public static function policy(array $overrides = []): string
    {
        $nonce = app()->bound('csp.nonce') ? app('csp.nonce') : '';

        $directives = array_merge([
            'default-src' => "'self'",
            'script-src' => "'self' 'nonce-{$nonce}'",
            'style-src' => "'self' 'nonce-{$nonce}'",
            'img-src' => "'self' data: ".self::GRAVATAR,
            'font-src' => "'self'",
            'connect-src' => "'self'",
            'frame-ancestors' => "'none'",
            'form-action' => "'self'",
            'base-uri' => "'self'",
            'object-src' => "'none'",
        ], $overrides);

        return implode('; ', array_map(fn ($name, $value) => "{$name} {$value}", array_keys($directives), $directives));
    }

    public const GRAVATAR = 'https://www.gravatar.com https://secure.gravatar.com';
}
