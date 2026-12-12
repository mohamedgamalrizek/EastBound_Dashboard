<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCeoReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->user()?->accessRole?->read_only && ! $request->isMethodSafe() && ! $request->routeIs('logout', 'notifications.update', 'notifications.read-all'), 403, 'View only — this account cannot change data.');

        return $next($request);
    }
}
