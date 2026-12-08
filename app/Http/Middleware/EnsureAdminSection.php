<?php

namespace App\Http\Middleware;

use App\Support\AdminMenu;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every administration route needs the permission of its section (see
 * AdminMenu::PERMISSIONS). Routes no section claims are refused.
 */
class EnsureAdminSection
{
    public function handle(Request $request, Closure $next): Response
    {
        $permission = AdminMenu::permissionForRoute($request->route()?->getName());

        abort_unless($permission && $request->user()?->can($permission), 403);

        return $next($request);
    }
}
