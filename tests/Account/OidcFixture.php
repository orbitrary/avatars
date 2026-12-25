<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Firebase\JWT\JWT;
use OpenSSLAsymmetricKey;
use Orbitrary\Analemma\Account\OidcProvider;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class OidcFixture
{
    private const BASE_URL = 'https://identity.example.test/application/o/';

    public const ISSUER = self::BASE_URL . 'analemma/';
    public const CALLBACK = 'http://localhost/login/callback';
    public const CLIENT_ID = 'analemma-test';
    public const CLIENT_SECRET = 'fixture-secret';
    public const EMAIL = 'quasar@example.test';

    public string $nonce = '';
    public int $exchanges = 0;
    public ?JsonMockResponse $tokenResponse = null;
    public ?JsonMockResponse $userInfoResponse = null;

    /** @var list<string> */
    public array $tokenAuthenticationMethods = ['client_secret_post', 'client_secret_basic'];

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
            'alg' => 'RS256',
            'n' => JWT::urlsafeB64Encode($details['rsa']['n']),
            'e' => JWT::urlsafeB64Encode($details['rsa']['e']),
        ];
    }

    public function provider(string $issuer = self::ISSUER, string $requireVerifiedEmail = '1'): OidcProvider
    {
        return new OidcProvider(
            new MockHttpClient($this->respond(...)),
            $issuer,
            self::CLIENT_ID,
            self::CLIENT_SECRET,
            self::CALLBACK,
            $requireVerifiedEmail,
        );
    }

    private function respond(string $method, string $url): JsonMockResponse
    {
        return match ([$method, $url]) {
            ['GET', self::ISSUER . '.well-known/openid-configuration'] => new JsonMockResponse([
                'issuer' => self::ISSUER,
                'authorization_endpoint' => self::BASE_URL . 'authorize/',
                'token_endpoint' => self::BASE_URL . 'token/',
                'jwks_uri' => self::ISSUER . 'jwks/',
                'userinfo_endpoint' => self::BASE_URL . 'userinfo/',
                'id_token_signing_alg_values_supported' => ['RS256'],
                'code_challenge_methods_supported' => ['plain', 'S256'],
                'token_endpoint_auth_methods_supported' => $this->tokenAuthenticationMethods,
            ]),
            ['GET', self::ISSUER . 'jwks/'] => new JsonMockResponse(['keys' => [$this->jwk]]),
            ['POST', self::BASE_URL . 'token/'] => $this->tokenResponse = $this->tokens(),
            ['GET', self::BASE_URL . 'userinfo/'] => $this->userInfoResponse = new JsonMockResponse($this->userInfo),
            default => throw new RuntimeException('Unexpected outgoing request in OIDC test.'),
        };
    }

    private function tokens(): JsonMockResponse
    {
        $this->exchanges++;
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
            'id_token' => JWT::encode(
                array_filter($claims, static fn (mixed $value): bool => $value !== null),
                $this->key,
                'RS256',
                'issuer-test-key',
            ),
            'access_token' => 'synthetic-access-token',
        ]);
    }
}
