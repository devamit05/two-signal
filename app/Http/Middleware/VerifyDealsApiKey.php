<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyDealsApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = trim((string) config('deals.api_key'));

        if ($expected === '') {
            return response()->json([
                'error' => 'Deals API is not configured. Set DEALS_API_KEY in .env.',
            ], 503);
        }

        $provided = $request->header('X-Api-Key')
            ?? $request->bearerToken()
            ?? $request->query('api_key');

        if (! is_string($provided) || ! hash_equals($expected, $provided)) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $next($request);
    }
}
