<?php

namespace App\Support;

use App\Models\Theme;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class Branding
{
    public function __construct(private readonly Settings $settings) {}

    public function name(): string
    {
        return $this->settings->get('app_name', config('app.name'));
    }

    /**
     * Path of the uploaded logo on the local disk, or null when the default is used.
     */
    public function logoPath(): ?string
    {
        $path = $this->settings->get('logo_path');

        return $path && Storage::disk('local')->exists($path) ? $path : null;
    }

    /**
     * The theme a user sees: their own choice, else the admin default.
     */
    public function theme(?User $user): ?Theme
    {
        if (! app(Installer::class)->isInstalled()) {
            return null;
        }

        $own = $user?->theme_id ? $user->theme : null;

        // Visitors and customers get the public portal's theme, if one is set.
        if (! $own && ! $user?->isStaff() && ($portalTheme = app(Settings::class)->get('portal_theme_id'))) {
            $own = Theme::find($portalTheme);
        }

        return $own ?? Theme::default();
    }

    /**
     * Versioned so browsers may cache it, yet pick up a switch or an edit at once.
     */
    public function themeUrl(?User $user): string
    {
        $theme = $this->theme($user);

        return route('theme.css', ['v' => $theme ? $theme->id.'-'.$theme->updated_at?->timestamp : '0']);
    }

    public function logoUrl(): string
    {
        // The version query string busts browser caches after a new upload.
        return route('branding.logo', ['v' => $this->settings->get('logo_version', 0)]);
    }

    /** Square PNG app icon for the home screen; see AppIcon. */
    public function iconUrl(int $size, bool $maskable = false): string
    {
        return route('branding.icon', array_filter([
            'size' => $size,
            'maskable' => $maskable ? 1 : null,
            'v' => app(AppIcon::class)->version(),
        ]));
    }

    /** Browser tab icon (PNG) made from the logo; see AppIcon::renderFavicon(). */
    public function faviconUrl(int $size): string
    {
        return route('branding.favicon', ['size' => $size, 'v' => app(AppIcon::class)->version()]);
    }

    /** Browser bar colour on phones: the top bar colour of the theme this user sees. */
    public function themeColor(?User $user): string
    {
        return $this->theme($user)?->color('surface') ?? '#ffffff';
    }
}
