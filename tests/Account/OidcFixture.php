<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Tests\Account;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use Orbitrary\Comet\Account\OidcProvider;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class OidcFixture
{
    public const ISSUER = 'https://identity.example.test/avatars';
    public const CALLBACK = 'http://localhost/login/callback';
    public const CLIENT_ID = 'avatars-test';
    public const EMAIL = 'quasar@example.test';

    public string $nonce = '';
    public string $requestBody = '';
    public int $exchanges = 0;

    /** @var array<string, mixed> */
    public array $claims = [];

    /** @var array<string, mixed> */
    public array $userInfo = [];

    private OpenSSLAsymmetricKey $key;

    /** @var array<string, string> */
    private array $jwk;

    public function __construct()
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $details = $key instanceof OpenSSLAsymmetricKey ? openssl_pkey_get_details($key) : false;
        if ($key === false || !isset($details['rsa']['n'], $details['rsa']['e'])) {
            throw new RuntimeException('Cannot generate the synthetic identity provider key.');
        }

        $this->key = $key;
        $this->jwk = [
            'kid' => 'issuer-test-key',
            'kty' => 'RSA',
            'use' => 'sig',
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']),
            'e' => JWT::urlsafeB64Encode($details['rsa']['e']),
        ];
    }

    public function provider(): OidcProvider
    {
        return new OidcProvider(
            new MockHttpClient($this->respond(...)),
            self::ISSUER,
            self::CLIENT_ID,
            'fixture-secret',
            self::CALLBACK,
        );
    }

    /** @param array<string, mixed> $options */
    private function respond(string $method, string $url, array $options): JsonMockResponse
    {
        return match ([$method, $url]) {
            ['GET', self::ISSUER . '/.well-known/openid-configuration'] => new JsonMockResponse([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::ISSUER . '/authorize',
                'token_endpoint' => self::ISSUER . '/token',
                'jwks_uri' => self::ISSUER . '/keys',
                'userinfo_endpoint' => self::ISSUER . '/userinfo',
                'code_challenge_methods_supported' => ['S256'],
                'token_endpoint_auth_methods_supported' => ['client_secret_post'],
            ]),
            ['GET', self::ISSUER . '/keys'] => new JsonMockResponse(['keys' => [$this->jwk]]),
            ['POST', self::ISSUER . '/token'] => $this->tokens($options['body'] ?? null),
            ['GET', self::ISSUER . '/userinfo'] => new JsonMockResponse($this->userInfo),
            default => throw new RuntimeException('Unexpected outgoing request in OIDC test.'),
        };
    }

    private function tokens(mixed $body): JsonMockResponse
    {
        $this->exchanges++;
        $this->requestBody = is_string($body) ? $body : '';
        $claims = $this->claims + [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => 'synthetic-user',
            'nonce' => $this->nonce,
            'iat' => time(),
            'exp' => time() + 300,
            'email' => self::EMAIL,
            'email_verified' => true,
        ];

        return new JsonMockResponse([
            'id_token' => JWT::encode($claims, $this->key, 'RS256', 'issuer-test-key'),
            'access_token' => 'synthetic-access-token',
        ]);
    }
}
