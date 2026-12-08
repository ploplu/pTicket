<?php

namespace App\Http\Controllers;

use App\Support\AppIcon;
use App\Support\Branding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandingController extends Controller
{
    public function logo(Branding $branding): StreamedResponse|BinaryFileResponse
    {
        if ($path = $branding->logoPath()) {
            return Storage::disk('local')->response($path, null, [
                'Cache-Control' => 'public, max-age=86400',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()->file(public_path('images/logo.svg'), ['Cache-Control' => 'public, max-age=86400']);
    }

    /**
     * Web app manifest: lets phones install the site to the home screen.
     */
    public function manifest(Branding $branding, AppIcon $icons): JsonResponse
    {
        $name = $branding->name();

        $iconList = [];
        foreach ([192, 512] as $size) {
            foreach (['any' => false, 'maskable' => true] as $purpose => $maskable) {
                $iconList[] = ['src' => $branding->iconUrl($size, $maskable), 'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose];
            }
        }

        return response()->json([
            'id' => '/',
            'name' => $name,
            'short_name' => mb_strimwidth($name, 0, 15, ''),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'theme_color' => $icons->background(),
            'background_color' => $branding->theme(null)?->color('bg') ?? '#f5f6f8',
            'icons' => $iconList,
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Square PNG app icon (home screen, app switcher).
     */
    public function icon(Request $request, AppIcon $icons, int $size): BinaryFileResponse
    {
        abort_unless(in_array($size, AppIcon::SIZES, true), 404);

        $path = $icons->path($size, $request->boolean('maskable'));

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/png',
            'Cache-Control' => $request->has('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Browser tab icon made from the logo (also served as /favicon.ico, which
     * browsers ask for by themselves; they accept a PNG there).
     */
    public function favicon(Request $request, AppIcon $icons, int $size): BinaryFileResponse
    {
        abort_unless(in_array($size, AppIcon::FAVICON_SIZES, true), 404);

        return response()->file(Storage::disk('local')->path($icons->path($size, favicon: true)), [
            'Content-Type' => 'image/png',
            // /favicon.ico has no version in its address: let browsers check again after a day.
            'Cache-Control' => $request->has('v') ? 'public, max-age=31536000, immutable' : 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * The active theme's CSS variables: the user's own choice, else the admin default.
     */
    public function themeCss(Request $request, Branding $branding): Response
    {
        $theme = $branding->theme($request->user());

        // The URL carries the theme id and version (Branding::themeUrl), so it can be cached long.
        return response($theme?->stylesheet() ?? '', 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => $request->has('v') ? 'private, max-age=31536000, immutable' : 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
