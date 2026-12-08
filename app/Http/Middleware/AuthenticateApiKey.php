<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates API requests with "X-Api-Key: tk_..." or "Authorization: Bearer tk_...".
 * Usage: ->middleware('api.key:tickets:read')
 */
class AuthenticateApiKey
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next, ?string $scope = null): Response
    {
        $plain = (string) ($request->header('X-Api-Key') ?: $request->bearerToken());
        $key = $plain !== '' ? ApiKey::findByPlain($plain) : null;

        if (! $key) {
            return response()->json(['message' => 'Invalid or missing API key.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        if ($scope && ! $key->can($scope)) {
            return response()->json(['message' => "This key lacks the {$scope} scope."], 403);
        }

        if ($this->settings->get('maintenance_mode', false) && ! $key->user->isAdmin()) {
            return response()->json(['message' => 'The system is in maintenance mode.'], 503);
        }

        // Record usage at most once a minute to avoid a write per request.
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::setUser($key->user);
        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
