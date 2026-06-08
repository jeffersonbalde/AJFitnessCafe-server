<?php

namespace App\Http\Middleware;

use App\Services\AdminPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminHasPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user || ! $user->is_admin) {
            abort(403, 'This action is unauthorized.');
        }

        $role = (string) ($user->role ?? ($user->is_admin ? 'owner' : 'customer'));
        if (! AdminPermissions::has($role, $permission)) {
            abort(403, 'Missing required permission.');
        }

        return $next($request);
    }
}

