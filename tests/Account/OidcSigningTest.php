<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use OpenSSLCertificateSigningRequest;
use Orbitrary\Analemma\Account\LoginAttempt;
use Orbitrary\Analemma\Account\OidcException;
use Orbitrary\Analemma\Account\OidcIdentity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OidcSigningTest extends TestCase
{
    #[DataProvider('certificateAlgorithms')]
    public function testVerifiesTokensSignedWithAnEcCertificate(
        string $opensslCurve,
        string $jwkCurve,
        int $coordinateSize,
        string $algorithm,
        bool $advertisesAlgorithm,
    ): void {
        [$privateKey, $jwk] = self::certificateKey($opensslCurve, $jwkCurve, $coordinateSize);
        if ($advertisesAlgorithm) {
            $jwk['alg'] = $algorithm;
        }

        $attempt = LoginAttempt::start();
        $token = self::identityToken($privateKey, $algorithm, $attempt);
        $identity = OidcIdentity::verify(
            $token,
            ['keys' => [$jwk]],
            OidcFixture::ISSUER,
            OidcFixture::CLIENT_ID,
            $attempt,
        );

        self::assertSame('synthetic-user', $identity->subject);
    }

    /** @return iterable<string, array{string, string, int, string, bool}> */
    public static function certificateAlgorithms(): iterable
    {
        yield 'P-256 certificate with advertised algorithm' => ['prime256v1', 'P-256', 32, 'ES256', true];
        yield 'P-384 certificate without advertised algorithm' => ['secp384r1', 'P-384', 48, 'ES384', false];
    }

    public function testRejectsAnAdvertisedAlgorithmThatDoesNotMatchTheCurve(): void
    {
        [$privateKey, $jwk] = self::certificateKey('prime256v1', 'P-256', 32);
        $jwk['alg'] = 'ES384';
        $attempt = LoginAttempt::start();
        $token = self::identityToken($privateKey, 'ES256', $attempt);

        $this->expectException(OidcException::class);
        OidcIdentity::verify($token, ['keys' => [$jwk]], OidcFixture::ISSUER, OidcFixture::CLIENT_ID, $attempt);
    }

    /** @return array{OpenSSLAsymmetricKey, array<string, string|list<string>>} */
    private static function certificateKey(string $opensslCurve, string $jwkCurve, int $coordinateSize): array
    {
        $privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $opensslCurve]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $privateKey);
        $details = openssl_pkey_get_details($privateKey);
        self::assertIsArray($details);
        $x = $details['ec']['x'] ?? null;
        $y = $details['ec']['y'] ?? null;
        self::assertIsString($x);
        self::assertIsString($y);

        return [$privateKey, [
            'kid' => 'certificate-test-key',
            'kty' => 'EC',
            'use' => 'sig',
            'crv' => $jwkCurve,
            'x' => JWT::urlsafeB64Encode(str_pad($x, $coordinateSize, "\0", STR_PAD_LEFT)),
            'y' => JWT::urlsafeB64Encode(str_pad($y, $coordinateSize, "\0", STR_PAD_LEFT)),
            'x5c' => [self::certificateBody($privateKey)],
        ]];
    }

    private static function certificateBody(OpenSSLAsymmetricKey $privateKey): string
    {
        $options = ['digest_alg' => 'sha256'];
        $request = openssl_csr_new(['commonName' => 'identity.example.test'], $privateKey, $options);
        self::assertInstanceOf(OpenSSLCertificateSigningRequest::class, $request);
        $certificate = openssl_csr_sign($request, null, $privateKey, 1, $options);
        self::assertInstanceOf(OpenSSLCertificate::class, $certificate);
        self::assertTrue(openssl_x509_export($certificate, $pem));

        return str_replace(["-----BEGIN CERTIFICATE-----", "-----END CERTIFICATE-----", "\r", "\n"], '', $pem);
    }

    private static function identityToken(
        OpenSSLAsymmetricKey $privateKey,
        string $algorithm,
        LoginAttempt $attempt,
    ): string {
        return JWT::encode([
            'iss' => OidcFixture::ISSUER,
            'aud' => OidcFixture::CLIENT_ID,
            'sub' => 'synthetic-user',
            'nonce' => $attempt->nonce,
            'iat' => time(),
            'exp' => time() + 300,
        ], $privateKey, $algorithm, 'certificate-test-key');
    }
}
