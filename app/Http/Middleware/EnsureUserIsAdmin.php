<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Restrict JSON API admin routes to users flagged as administrators.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $isAdmin = $user && ($user->is_admin || in_array((string) $user->role, ['owner', 'manager', 'staff', 'viewer'], true));
        if (! $isAdmin) {
            abort(403, 'This action is unauthorized.');
        }

        return $next($request);
    }
}
