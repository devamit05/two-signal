<?php

namespace App\Http\Middleware;

use App\Contracts\VerifiesFirebaseIdTokens;
use App\Exceptions\FirebaseIdTokenException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyFirebaseIdToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $jwt = $request->bearerToken();
        if (! is_string($jwt) || $jwt === '') {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        try {
            $firebaseUid = app(VerifiesFirebaseIdTokens::class)->subject($jwt);
        } catch (FirebaseIdTokenException $exception) {
            $message = $exception->status === 503
                ? 'Push API is not configured.'
                : 'Unauthorized';

            return response()->json(['error' => $message], $exception->status);
        }

        $request->attributes->set('firebase_uid', $firebaseUid);

        return $next($request);
    }
}
