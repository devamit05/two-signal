<?php

namespace App\Services\Firebase;

use App\Contracts\VerifiesFirebaseIdTokens;
use App\Exceptions\FirebaseIdTokenException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class FirebaseIdTokenVerifier implements VerifiesFirebaseIdTokens
{
    private const CERT_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    public function subject(string $jwt): string
    {
        $projectId = trim((string) config('push.firebase.project_id'));
        if ($projectId === '') {
            throw new FirebaseIdTokenException('Firebase project is not configured.', 503);
        }

        if (strlen($jwt) > 8192 || substr_count($jwt, '.') !== 2) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        [$encodedHeader, $encodedPayload, $encodedSignature] = explode('.', $jwt, 3);
        $header = $this->jsonSegment($encodedHeader);
        $payload = $this->jsonSegment($encodedPayload);

        if (($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null) || $header['kid'] === '') {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        $certificate = $this->certificates()[$header['kid']] ?? null;
        if (! is_string($certificate) || $certificate === '') {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        $publicKey = openssl_pkey_get_public($certificate);
        if ($publicKey === false) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        $signature = $this->base64UrlDecode($encodedSignature);
        if (openssl_verify($encodedHeader.'.'.$encodedPayload, $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        return $this->subjectFromClaims($payload, $projectId);
    }

    /**
     * @return array<string, string>
     */
    private function certificates(): array
    {
        try {
            /** @var array<string, string> $certificates */
            $certificates = Cache::remember('firebase.id-token.certs', 3600, function (): array {
                $response = Http::timeout(5)
                    ->acceptJson()
                    ->get(self::CERT_URL);

                $body = $response->json();
                if (! $response->successful() || ! is_array($body) || $body === []) {
                    throw new FirebaseIdTokenException('Firebase certificates are unavailable.', 503);
                }

                return $body;
            });
        } catch (FirebaseIdTokenException $exception) {
            throw $exception;
        } catch (ConnectionException) {
            throw new FirebaseIdTokenException('Firebase certificates are unavailable.', 503);
        }

        return $certificates;
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonSegment(string $segment): array
    {
        $decoded = json_decode($this->base64UrlDecode($segment), true);
        if (! is_array($decoded)) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function subjectFromClaims(array $claims, string $projectId): string
    {
        $subject = $claims['sub'] ?? null;
        if (! is_string($subject) || $subject === '' || strlen($subject) > 128) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        if (($claims['aud'] ?? null) !== $projectId) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        if (($claims['iss'] ?? null) !== 'https://securetoken.google.com/'.$projectId) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        $now = time();
        if (! is_numeric($claims['exp'] ?? null) || (int) $claims['exp'] <= $now) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        if (! is_numeric($claims['iat'] ?? null) || (int) $claims['iat'] > $now + 300) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        return $subject;
    }

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder !== 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new FirebaseIdTokenException('Unauthorized');
        }

        return $decoded;
    }
}
