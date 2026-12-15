<?php

namespace App\Services\Fcm;

use App\Exceptions\FcmRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FcmClient
{
    /**
     * @param  array<string, string>  $data
     */
    public function send(string $token, string $title, string $body, array $data, ?string $imageUrl, string $collapseKey): string
    {
        $message = $this->message($token, $title, $body, $data, $imageUrl, $collapseKey);
        $encoded = json_encode($message);
        if ($encoded !== false && strlen($encoded) > 4096) {
            throw new FcmRequestException('FCM payload is larger than 4KB.', 'PAYLOAD_TOO_LARGE');
        }

        $projectId = trim((string) config('push.firebase.project_id'));
        if ($projectId === '') {
            throw new RuntimeException('FCM is not configured. Set FIREBASE_PROJECT_ID.');
        }

        try {
            $response = Http::withToken($this->accessToken())
                ->connectTimeout(3)
                ->timeout(10)
                ->acceptJson()
                ->post('https://fcm.googleapis.com/v1/projects/'.$projectId.'/messages:send', [
                    'message' => $message,
                ]);
        } catch (ConnectionException) {
            throw new FcmRequestException('FCM did not respond.', 'UNAVAILABLE', retryable: true);
        }

        $bodyJson = $response->json();
        if ($response->successful() && is_string($bodyJson['name'] ?? null)) {
            return $bodyJson['name'];
        }

        $errorCode = $this->errorCode(is_array($bodyJson) ? $bodyJson : []);
        $invalid = in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'SENDER_ID_MISMATCH'], true);
        $retryable = $response->status() === 429 || $response->serverError();

        throw new FcmRequestException(
            $invalid ? 'FCM token is no longer valid.' : 'FCM rejected the message.',
            $errorCode,
            retryable: $retryable && ! $invalid,
            invalidToken: $invalid,
            httpStatus: $response->status(),
        );
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function message(string $token, string $title, string $body, array $data, ?string $imageUrl, string $collapseKey): array
    {
        $ttl = max(1, (int) config('push.ttl_seconds', 86400));
        $message = [
            'token' => $token,
            'notification' => [
                'title' => $title,
                'body' => $body,
            ],
            'data' => $data,
            'android' => [
                'priority' => 'HIGH',
                'ttl' => $ttl.'s',
                'collapse_key' => $collapseKey,
            ],
            'apns' => [
                'headers' => [
                    'apns-collapse-id' => $collapseKey,
                    'apns-expiration' => (string) (time() + $ttl),
                ],
                'payload' => [
                    'aps' => [
                        'sound' => 'default',
                    ],
                ],
            ],
        ];

        if (is_string($imageUrl) && $imageUrl !== '') {
            $message['notification']['image'] = $imageUrl;
            $message['apns']['payload']['aps']['mutable-content'] = 1;
            $message['apns']['fcm_options'] = ['image' => $imageUrl];
        }

        return $message;
    }

    private function accessToken(): string
    {
        $token = Cache::remember('fcm.access_token', 3000, function (): string {
            $credentials = $this->credentials();
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(10)
                ->acceptJson()
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $this->assertion($credentials),
                ]);

            $accessToken = $response->json('access_token');
            if (! $response->successful() || ! is_string($accessToken) || $accessToken === '') {
                throw new FcmRequestException('FCM authorization failed.', 'UNAUTHENTICATED', retryable: $response->status() === 429 || $response->serverError(), httpStatus: $response->status());
            }

            return $accessToken;
        });

        return $token;
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private function credentials(): array
    {
        $path = trim((string) config('push.firebase.credentials'));
        if ($path === '' || ! is_file($path)) {
            throw new RuntimeException('FCM credentials file is missing. Set FIREBASE_CREDENTIALS to the service account JSON path.');
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        $email = is_array($decoded) ? ($decoded['client_email'] ?? null) : null;
        $privateKey = is_array($decoded) ? ($decoded['private_key'] ?? null) : null;
        if (! is_string($email) || $email === '' || ! is_string($privateKey) || $privateKey === '') {
            throw new RuntimeException('FCM credentials file is missing client_email or private_key.');
        }

        return [
            'client_email' => $email,
            'private_key' => $privateKey,
        ];
    }

    /**
     * @param  array{client_email: string, private_key: string}  $credentials
     */
    private function assertion(array $credentials): string
    {
        $now = time();
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $payload = $this->base64Url(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $privateKey = openssl_pkey_get_private($credentials['private_key']);
        if ($privateKey === false) {
            throw new RuntimeException('FCM credentials private key could not be read.');
        }

        $signed = openssl_sign($header.'.'.$payload, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if ($signed !== true) {
            throw new RuntimeException('FCM credentials could not sign the access token.');
        }

        return $header.'.'.$payload.'.'.$this->base64Url($signature);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function errorCode(array $body): ?string
    {
        $details = $body['error']['details'] ?? [];
        if (! is_array($details)) {
            return null;
        }

        foreach ($details as $detail) {
            if (is_array($detail) && is_string($detail['errorCode'] ?? null)) {
                return $detail['errorCode'];
            }
        }

        $status = $body['error']['status'] ?? null;

        return is_string($status) ? $status : null;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
