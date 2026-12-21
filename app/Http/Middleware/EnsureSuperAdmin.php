<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits a route to the super admin (the 'admin' role), whatever the
 * role_permissions table grants other roles. Used for settings that hand
 * out access to outside systems, such as the accounting software links.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Only the super admin can change this.');

        return $next($request);
    }
}
