<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('two-factor.login', 'two-factor.login.store') && $request->session()->has('login.id')) {
            $user = User::find($request->session()->get('login.id'));
            $staffPortal = $request->session()->get('login.b2b_staff', false);
            if (! $user || ! $user->active || ! $user->accessRole || $user->usesB2bStaffPortal() !== $staffPortal) {
                $request->session()->forget(['login.id', 'login.remember', 'login.b2b_staff']);

                return to_route($staffPortal ? 'b2b.login' : 'login');
            }
        }

        if ($request->user() && (! $request->user()->active || ! $request->user()->accessRole)) {
            $staffPortal = $request->user()->usesB2bStaffPortal();
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route($staffPortal ? 'b2b.login' : 'login');
        }

        return $next($request);
    }
}
