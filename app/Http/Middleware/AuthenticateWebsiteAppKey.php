<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateWebsiteAppKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKey = config('services.website.app_key');
        $key = $request->header('X-App-Key');

        if (is_string($configuredKey) && $configuredKey !== '' && (! is_string($key) || ! hash_equals($configuredKey, $key))) {
            return response()->json(['success' => false, 'message' => 'Missing or invalid X-App-Key.'], 401);
        }

        return $next($request);
    }
}
