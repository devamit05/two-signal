<?php

namespace Tests\Unit;

use App\Exceptions\FirebaseIdTokenException;
use App\Services\Firebase\FirebaseIdTokenVerifier;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class FirebaseIdTokenVerifierTest extends TestCase
{
    private OpenSSLAsymmetricKey $privateKey;

    private string $certificate;

    protected function setUp(): void
    {
        parent::setUp();

        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $this->privateKey = $key;

        $csr = openssl_csr_new(['CN' => 'test'], $this->privateKey);
        $this->assertNotFalse($csr);
        $signed = openssl_csr_sign($csr, null, $this->privateKey, 1);
        $this->assertNotFalse($signed);
        $exported = '';
        $this->assertTrue(openssl_x509_export($signed, $exported));
        $this->certificate = $exported;

        config(['push.firebase.project_id' => 'bricksearch']);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.googleapis.com/*' => Http::response(['test-key' => $this->certificate]),
        ]);
    }

    public function test_a_signed_firebase_token_returns_the_subject(): void
    {
        $uid = app(FirebaseIdTokenVerifier::class)->subject($this->token());

        $this->assertSame('firebase-1', $uid);
    }

    public function test_missing_project_id_is_unavailable(): void
    {
        config(['push.firebase.project_id' => '']);

        $this->expectException(FirebaseIdTokenException::class);
        $this->expectExceptionCode(0);

        try {
            app(FirebaseIdTokenVerifier::class)->subject($this->token());
        } catch (FirebaseIdTokenException $exception) {
            $this->assertSame(503, $exception->status);
            throw $exception;
        }
    }

    public function test_expired_wrong_audience_and_bad_signature_are_rejected(): void
    {
        $verifier = app(FirebaseIdTokenVerifier::class);

        foreach ([
            $this->token(['exp' => time() - 10]),
            $this->token(['aud' => 'other-project']),
            $this->token([], $this->otherKey()),
        ] as $jwt) {
            try {
                $verifier->subject($jwt);
                $this->fail('Expected the token to be rejected.');
            } catch (FirebaseIdTokenException $exception) {
                $this->assertSame(401, $exception->status);
            }
        }
    }

    public function test_none_algorithm_is_rejected_without_calling_google(): void
    {
        $header = $this->base64Url(json_encode(['alg' => 'none', 'kid' => 'test-key'], JSON_THROW_ON_ERROR));
        $payload = $this->base64Url(json_encode($this->claims(), JSON_THROW_ON_ERROR));

        try {
            app(FirebaseIdTokenVerifier::class)->subject($header.'.'.$payload.'.');
            $this->fail('Expected the token to be rejected.');
        } catch (FirebaseIdTokenException $exception) {
            $this->assertSame(401, $exception->status);
        }

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function token(array $overrides = [], ?OpenSSLAsymmetricKey $key = null): string
    {
        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'kid' => 'test-key'], JSON_THROW_ON_ERROR));
        $payload = $this->base64Url(json_encode($this->claims($overrides), JSON_THROW_ON_ERROR));
        $signingKey = $key ?? $this->privateKey;
        $this->assertTrue(openssl_sign($header.'.'.$payload, $signature, $signingKey, OPENSSL_ALGO_SHA256));

        return $header.'.'.$payload.'.'.$this->base64Url($signature);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function claims(array $overrides = []): array
    {
        return array_merge([
            'sub' => 'firebase-1',
            'aud' => 'bricksearch',
            'iss' => 'https://securetoken.google.com/bricksearch',
            'iat' => time(),
            'exp' => time() + 3600,
        ], $overrides);
    }

    private function otherKey(): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);

        return $key;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
