<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use SensitiveParameter;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Confidential OIDC client for a single operator-configured provider. */
final readonly class OidcProvider
{
    private bool $requireVerifiedEmail;

    public function __construct(
        private HttpClientInterface $http,
        private string $issuer,
        private string $clientId,
        #[SensitiveParameter]
        private string $clientSecret,
        private string $redirectUri,
        string $requireVerifiedEmail = '1',
    ) {
        // Only an explicit opt-out may disable the email verification requirement.
        $this->requireVerifiedEmail = $requireVerifiedEmail !== '0';
    }

    public function enabled(): bool
    {
        return $this->issuer !== '' && $this->clientId !== ''
            && $this->clientSecret !== '' && $this->redirectUri !== '';
    }

    public function authorizationUrl(LoginAttempt $attempt): string
    {
        $metadata = $this->metadata();
        $authorization = self::httpsEndpoint($metadata['authorization_endpoint'] ?? null);
        $methods = $metadata['code_challenge_methods_supported'] ?? ['S256'];
        if (!is_array($methods) || !in_array('S256', $methods, true)) {
            throw new OidcException('The provider must support PKCE with S256.');
        }

        $query = http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => 'openid email',
            'state' => $attempt->state,
            'nonce' => $attempt->nonce,
            'code_challenge' => $attempt->challenge(),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);

        return $authorization . (str_contains($authorization, '?') ? '&' : '?') . $query;
    }

    public function authenticatedEmailHash(
        #[SensitiveParameter]
        string $code,
        LoginAttempt $attempt,
        ?string $responseIssuer,
    ): string {
        if ($responseIssuer !== null && $responseIssuer !== $this->issuer) {
            throw new OidcException('The provider returned an unexpected issuer.');
        }

        $metadata = $this->metadata();
        $tokens = $this->exchange($code, $attempt, $metadata);
        $idToken = $tokens['id_token'] ?? null;
        if (!is_string($idToken) || strlen($idToken) > 16384) {
            throw new OidcException('The provider did not return an identity token.');
        }

        $jwks = $this->request('GET', self::httpsEndpoint($metadata['jwks_uri'] ?? null));
        $identity = OidcIdentity::verify($idToken, $jwks, $this->issuer, $this->clientId, $attempt);

        $userInfo = $identity->needsUserInfo($this->requireVerifiedEmail)
            ? $this->userInfo($metadata, $tokens['access_token'] ?? null)
            : [];

        return $identity->emailHash($userInfo, $this->requireVerifiedEmail);
    }

    /** @return array<array-key, mixed> */
    private function metadata(): array
    {
        self::httpsEndpoint($this->issuer);
        if (str_contains($this->issuer, '?')) {
            throw new OidcException('The issuer URL cannot contain a query.');
        }
        $this->validateRedirectUri();

        $metadata = $this->request('GET', rtrim($this->issuer, '/') . '/.well-known/openid-configuration');
        if (($metadata['issuer'] ?? null) !== $this->issuer) {
            throw new OidcException('The discovery document does not match the configured issuer.');
        }

        return $metadata;
    }

    /**
     * @param array<array-key, mixed> $metadata
     * @return array<array-key, mixed>
     */
    private function exchange(#[SensitiveParameter] string $code, LoginAttempt $attempt, array $metadata): array
    {
        $endpoint = self::httpsEndpoint($metadata['token_endpoint'] ?? null);
        $options = [
            'body' => [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri,
                'code_verifier' => $attempt->verifier,
            ],
        ];
        $methods = $metadata['token_endpoint_auth_methods_supported'] ?? ['client_secret_basic'];
        if (is_array($methods) && in_array('client_secret_basic', $methods, true)) {
            $options['auth_basic'] = [urlencode($this->clientId), urlencode($this->clientSecret)];
        } elseif (is_array($methods) && in_array('client_secret_post', $methods, true)) {
            $options['body']['client_id'] = $this->clientId;
            $options['body']['client_secret'] = $this->clientSecret;
        } else {
            throw new OidcException('The provider must support client secret authentication.');
        }

        return $this->request('POST', $endpoint, $options);
    }

    /**
     * @param array<array-key, mixed> $metadata
     * @return array<array-key, mixed>
     */
    private function userInfo(array $metadata, #[SensitiveParameter] mixed $accessToken): array
    {
        if (!isset($metadata['userinfo_endpoint']) || !is_string($accessToken) || $accessToken === '') {
            return [];
        }

        return $this->request('GET', self::httpsEndpoint($metadata['userinfo_endpoint']), [
            'auth_bearer' => $accessToken,
        ]);
    }

    /**
     * @param array<string, mixed> $options
     * @return array<array-key, mixed>
     */
    private function request(string $method, string $url, #[SensitiveParameter] array $options = []): array
    {
        try {
            $response = $this->http->request($method, $url, $options + [
                'headers' => ['Accept' => 'application/json'],
                'max_redirects' => 0,
                'max_duration' => 5.0,
                'extra' => ['trace_content' => false],
            ]);
            if ($response->getStatusCode() === 200) {
                return $response->toArray();
            }
        } catch (ExceptionInterface) {
            throw new OidcException('The identity provider could not be reached.');
        }

        throw new OidcException('The identity provider rejected the request.');
    }

    private static function httpsEndpoint(mixed $url): string
    {
        if (!is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new OidcException('The provider URL is invalid.');
        }

        $parts = parse_url($url);
        if (
            ($parts['scheme'] ?? null) !== 'https'
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
        ) {
            throw new OidcException('Provider URLs must use HTTPS and contain no user info or fragments.');
        }

        return $url;
    }

    private function validateRedirectUri(): void
    {
        $parts = parse_url($this->redirectUri);
        if (
            !filter_var($this->redirectUri, FILTER_VALIDATE_URL) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])
        ) {
            throw new OidcException('The sign-in callback URL is invalid.');
        }

        $https = ($parts['scheme'] ?? null) === 'https';
        $loopback = ($parts['scheme'] ?? null) === 'http'
            && in_array($parts['host'] ?? null, ['localhost', '127.0.0.1', '[::1]'], true);
        if (!$https && !$loopback) {
            throw new OidcException('The sign-in callback must use HTTPS outside local development.');
        }
    }
}
