<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Theme;
use App\Support\Settings;
use App\Support\Translations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Every signed-in user picks a theme, or follows the default. Customers also
 * pick the language of the portal and of the emails they get (staff work in
 * English, so they are not offered one).
 */
class AppearanceController extends Controller
{
    public function __construct(private readonly Translations $translations) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('account.appearance', [
            'themes' => Theme::orderByDesc('is_system')->orderBy('name')->get(),
            'default' => $this->followedTheme($request),
            'current' => $user->theme_id,
            'locales' => $this->offersLanguage($request) ? $this->translations->locales() : [],
            'locale' => $user->locale,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $offersLanguage = $this->offersLanguage($request);

        $data = $request->validate([
            'theme_id' => ['nullable', 'integer', 'exists:themes,id'],
            'locale' => ['nullable', 'string', Rule::in(array_keys($this->translations->locales()))],
        ]);

        $user = $request->user();
        $user->forceFill(['theme_id' => $data['theme_id'] ?? null]);

        if ($offersLanguage) {
            $user->forceFill(['locale' => $data['locale'] ?? null]);

            // The profile choice wins over an earlier pick in the language menu.
            $data['locale'] ?? null
                ? $request->session()->put('locale', $data['locale'])
                : $request->session()->forget('locale');
        }

        $user->save();

        return redirect()->route('account.appearance')->with('status', __('account.appearance_saved'));
    }

    private function offersLanguage(Request $request): bool
    {
        return ! $request->user()->isStaff() && count($this->translations->locales()) > 1;
    }

    /**
     * The theme a user without their own choice gets: the portal theme for
     * customers (when set), else the default.
     */
    private function followedTheme(Request $request): ?Theme
    {
        if (! $request->user()->isStaff() && ($portal = app(Settings::class)->get('portal_theme_id'))) {
            return Theme::find($portal) ?? Theme::default();
        }

        return Theme::default();
    }
}
