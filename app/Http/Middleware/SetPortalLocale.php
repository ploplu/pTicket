<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use App\Support\Translations;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chooses the language for visitors and customers (staff keep English):
 * a ?lang= choice (remembered in the session, and on a customer's account),
 * else the session, else the customer's saved language, else the browser's
 * preferred language among the enabled ones (unless switched off), else the
 * portal default (both in Administration → Customer portal → Portal settings).
 */
class SetPortalLocale
{
    public function __construct(private readonly Translations $translations, private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isStaff()) {
            // Set explicitly: in a long-running process the last visitor's language would linger.
            app()->setLocale(config('ticket.staff_locale'));
            Carbon::setLocale(config('ticket.staff_locale'));

            return $next($request);
        }

        $locales = array_keys($this->translations->locales());

        if (($choice = $request->query('lang')) && is_string($choice) && in_array($choice, $locales, true)) {
            $request->session()->put('locale', $choice);

            if ($user && $user->locale !== $choice) {
                $user->forceFill(['locale' => $choice])->save();
            }
        }

        $locale = collect([
            $request->hasSession() ? $request->session()->get('locale') : null,
            $user?->locale,
            // Unless switched off in the portal settings, the browser's language comes before the default.
            $this->settings->get('portal_browser_locale', true) ? $this->browserLocale($request, $locales) : null,
            $this->translations->defaultLocale(),
        ])->first(fn ($code) => is_string($code) && in_array($code, $locales, true));

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        return $next($request);
    }

    /**
     * The first browser language we offer ("fr_LU" also matches "fr"), or null.
     * (Request::getPreferredLanguage() would return our first language instead
     * of null when nothing matches, which would override the chosen default.)
     *
     * @param  list<string>  $locales
     */
    private function browserLocale(Request $request, array $locales): ?string
    {
        foreach ($request->getLanguages() as $language) {
            foreach ([$language, strtolower((string) strtok($language, '_'))] as $candidate) {
                if (in_array($candidate, $locales, true)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
