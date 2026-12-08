<?php

namespace App\Http\Controllers;

use App\Support\ThunderbirdAddon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The Thunderbird add-on package and its update manifest. Public on purpose:
 * Thunderbird fetches updates without a session, and the package holds no
 * secrets (each agent enters their own API key).
 */
class ThunderbirdController extends Controller
{
    public function download(ThunderbirdAddon $addon, ?string $version = null): StreamedResponse
    {
        abort_unless($addon->available(), 404);
        $meta = $addon->package();
        abort_if($version !== null && $version !== $meta['version'], 404);

        return Storage::disk('local')->download($meta['path'], "helpdesk-{$meta['version']}.xpi", [
            'Content-Type' => 'application/x-xpinstall',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updates(ThunderbirdAddon $addon): JsonResponse
    {
        abort_unless($addon->available(), 404);

        return response()->json($addon->updateManifest(), 200, ['Cache-Control' => 'no-cache'], JSON_UNESCAPED_SLASHES);
    }
}
