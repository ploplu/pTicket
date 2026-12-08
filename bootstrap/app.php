<?php

use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\CountryFilter;
use App\Http\Middleware\DenyDuringMaintenance;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\ForceJson;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetPortalLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Appended so they run after TrustProxies: the scheme and client IP must
        // already reflect X-Forwarded-* headers from a trusted reverse proxy.
        $middleware->append([SecurityHeaders::class, ForceHttps::class, CountryFilter::class, EnsureInstalled::class]);
        $middleware->appendToGroup('web', [EnsureAccountActive::class, DenyDuringMaintenance::class, SetPortalLocale::class]);
        $middleware->prependToGroup('api', ForceJson::class);
        // Read before the framework boots (storage/framework/maintenance.php) and signed with
        // the maintenance secret: the admin running an update passes the maintenance page with it.
        $middleware->encryptCookies(except: ['laravel_maintenance']);

        $middleware->alias([
            'staff' => EnsureStaff::class,
            'admin.section' => \App\Http\Middleware\EnsureAdminSection::class,
            'api.key' => AuthenticateApiKey::class,
            'captcha' => \App\Http\Middleware\RequireCaptcha::class,
        ]);

        // Signed-in users who open /login go home; guests hitting protected pages go to /login.
        $middleware->redirectUsersTo(fn () => route('home'));
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
