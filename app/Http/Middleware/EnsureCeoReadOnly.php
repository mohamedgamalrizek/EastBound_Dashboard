<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCeoReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $request->routeIs(
            'passkey.registration-options', 'passkey.store', 'passkey.destroy',
            'two-factor.enable', 'two-factor.disable', 'two-factor.confirm',
            'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes',
        )) {
            abort_unless($user->can('account.security.update'), 403);
        }
        abort_if($user?->accessRole?->read_only && ! $request->isMethodSafe() && ! $request->routeIs('logout', 'notifications.update', 'notifications.read-all'), 403, 'View only — this account cannot change data.');

        return $next($request);
    }
}
