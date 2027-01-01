<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('role:owner,clerk'). Super admins always pass.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        abort_if($user === null || ! $user->is_active, 403);

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        abort_unless($user->hasRole(...array_map(UserRole::from(...), $roles)), 403);

        return $next($request);
    }
}
