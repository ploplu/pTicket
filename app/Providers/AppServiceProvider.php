<?php

namespace App\Providers;

use App\Auth\Permissions;
use App\Models\User;
use App\Support\Audit;
use App\Support\Branding;
use App\Support\DatabaseTranslationLoader;
use App\Support\GeoIp;
use App\Support\Installer;
use App\Support\JobLog;
use App\Support\Settings;
use App\Support\Translations;
use App\Tickets\TicketFilters;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Installer::class);
        $this->app->bind(\App\Auth\Directory\Directory::class, \App\Auth\Directory\LdapDirectory::class);
        $this->app->singleton(Settings::class);
        $this->app->singleton(Branding::class);
        $this->app->singleton(GeoIp::class);
        $this->app->singleton(Translations::class);

        // Texts edited in Administration → Languages override the language files.
        $this->app->extend('translation.loader', fn ($loader) => new DatabaseTranslationLoader($loader));

        // The session and cache tables do not exist before setup has run.
        if (! $this->app->make(Installer::class)->isInstalled()) {
            if (config('session.driver') === 'database') {
                config(['session.driver' => 'file']);
            }

            if (config('cache.default') === 'database') {
                config(['cache.default' => 'file']);
            }
        }
    }

    public function boot(): void
    {
        // Needed behind a TLS-terminating proxy so request()->secure() is accurate.
        if ($proxies = config('ticket.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        if (config('ticket.force_https') && $this->app->make(Installer::class)->isInstalled()) {
            URL::forceScheme('https');
        }

        // Surface lazy loading and silently dropped attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Every permission is an ability ("ticket:export", "audit:read", …);
        // "admin" means: may open at least one section of the administration.
        foreach (Permissions::all() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }
        Gate::define('admin', fn (User $user) => $user->canAdminister());
        // Sections only the Admin role may open, whatever other roles are granted.
        Gate::define('admin-account', fn (User $user) => $user->is_active && $user->isAdmin());

        // Sign-ins and sign-outs go to the audit log (failures are logged where they happen).
        Event::listen(Login::class, fn (Login $event) => $event->user instanceof User
            ? app(Audit::class)->record('auth.login', $event->user, ['remember' => $event->remember], $event->user) : null);
        Event::listen(Logout::class, fn (Logout $event) => $event->user instanceof User
            ? app(Audit::class)->record('auth.logout', $event->user, [], $event->user) : null);

        // Queued jobs and scheduled tasks go to the jobs log.
        JobLog::register($this->app['events']);

        // Per API key (or per IP for requests without one).
        RateLimiter::for('api', function (Request $request) {
            $key = (string) ($request->header('X-Api-Key') ?: $request->bearerToken());

            return Limit::perMinute((int) config('ticket.api_rate_limit', 120))
                ->by($key !== '' ? 'key:'.hash('sha256', $key) : 'ip:'.$request->ip());
        });

        // Ticket filters with counts for the staff sidebar.
        View::composer('layouts.base', function ($view) {
            $user = auth()->user();
            $view->with('sidebar', $user?->isStaff() ? app(TicketFilters::class)->sidebar($user) : null);
            // Header/footer links of the portal: for visitors and customers, not on staff screens.
            $view->with('portalLinks', ! $user?->isStaff() && app(Installer::class)->isInstalled()
                ? \App\Models\PortalLink::shown() : ['header' => collect(), 'footer' => collect()]);
        });

        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');
    }
}
