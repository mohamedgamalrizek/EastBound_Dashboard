<?php

namespace App\Http\Middleware;

use App\Models\SystemSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateLeadAppKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('X-App-Key');
        $hash = SystemSetting::query()->whereKey(1)->value('lead_api_key_hash');
        if (! is_string($key) || strlen($key) > 256 || ! $hash || ! hash_equals($hash, hash('sha256', $key))) {
            return response()->json(['message' => 'Missing or invalid X-App-Key.'], 401);
        }
        if (! $request->isJson()) {
            return response()->json(['message' => 'Content-Type must be application/json.'], 415);
        }
        if (strlen($request->getContent()) > 65536) {
            return response()->json(['message' => 'Request body exceeds 64 KB.'], 413);
        }
        try {
            $body = json_decode($request->getContent(), false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return response()->json(['message' => 'Malformed JSON body.'], 400);
        }
        if (! is_object($body)) {
            return response()->json(['message' => 'The JSON body must be an object.'], 400);
        }

        return $next($request);
    }
}
