<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyRevenueCatWebhook
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = trim((string) config('revenuecat.webhook_auth'));

        if ($expected === '') {
            return response()->json([
                'error' => 'RevenueCat webhook is not configured. Set REVENUECAT_WEBHOOK_AUTH in .env.',
            ], 503);
        }

        $authorization = trim((string) $request->header('Authorization', ''));
        $bearer = trim((string) ($request->bearerToken() ?? ''));
        $withoutScheme = trim((string) preg_replace('/^Bearer\s+/i', '', $authorization));

        $authorized = $this->matches($expected, $authorization)
            || $this->matches($expected, $bearer)
            || $this->matches($expected, $withoutScheme);

        if (! $authorized) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        return $next($request);
    }

    private function matches(string $expected, string $provided): bool
    {
        if ($provided === '' || strlen($expected) !== strlen($provided)) {
            return false;
        }

        return hash_equals($expected, $provided);
    }
}
