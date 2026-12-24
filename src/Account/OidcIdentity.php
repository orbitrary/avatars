<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Account;

use DomainException;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use InvalidArgumentException;
use SensitiveParameter;
use UnexpectedValueException;

final readonly class OidcIdentity
{
    private function __construct(
        public string $subject,
        private mixed $email,
        private mixed $emailVerified,
    ) {
    }

    /**
     * Verifies an ID token issued for this client and pending login.
     *
     * @param array<array-key, mixed> $jwks
     */
    public static function verify(
        #[SensitiveParameter]
        string $token,
        array $jwks,
        string $issuer,
        string $clientId,
        LoginAttempt $attempt,
    ): self {
        $keys = self::signingKeys($jwks);
        try {
            $verificationKey = count($keys) === 1 ? array_values($keys)[0] : $keys;
            $claims = JWT::decode($token, $verificationKey);
        } catch (DomainException | UnexpectedValueException | InvalidArgumentException) {
            throw new OidcException('The identity token could not be verified.');
        }

        self::validateClaims((array) $claims, $issuer, $clientId, $attempt);
        $subject = $claims->sub ?? null;
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255) {
            throw new OidcException('The identity token has an invalid subject.');
        }

        return new self($subject, $claims->email ?? null, $claims->email_verified ?? null);
    }

    public function needsUserInfo(): bool
    {
        return ($this->emailVerified === null || $this->email === null) && $this->emailVerified !== false;
    }

    /** @param array<array-key, mixed> $userInfo */
    public function emailHash(array $userInfo = []): string
    {
        $email = $this->verifiedEmail($userInfo);
        try {
            return EmailAvatar::hash($email);
        } catch (InvalidArgumentException) {
            throw new OidcException('The provider returned an unsupported email address.');
        }
    }

    /** @param array<array-key, mixed> $userInfo */
    private function verifiedEmail(array $userInfo): string
    {
        if ($this->emailVerified === true && is_string($this->email)) {
            return $this->email;
        }

        $email = $userInfo['email'] ?? null;
        if (
            $this->emailVerified !== false
            && ($userInfo['sub'] ?? null) === $this->subject
            && ($userInfo['email_verified'] ?? null) === true
            && is_string($email)
            && ($this->email === null || $this->email === $email)
        ) {
            return $email;
        }

        throw new OidcException('A verified email address is required.');
    }

    /**
     * @param array<array-key, mixed> $jwks
     * @return non-empty-array<array-key, \Firebase\JWT\Key>
     */
    private static function signingKeys(array $jwks): array
    {
        $keys = [];
        foreach (is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [] as $key) {
            if (
                is_array($key)
                && ($key['kty'] ?? null) === 'RSA'
                && ($key['use'] ?? 'sig') === 'sig'
                && ($key['alg'] ?? 'RS256') === 'RS256'
            ) {
                $keys[] = $key;
            }
        }

        try {
            $parsed = JWK::parseKeySet(['keys' => $keys], 'RS256');
        } catch (DomainException | UnexpectedValueException | InvalidArgumentException) {
            throw new OidcException('The provider returned invalid signing keys.');
        }

        if ($parsed === []) {
            throw new OidcException('The provider supplied no supported signing key.');
        }

        return $parsed;
    }

    /** @param array<array-key, mixed> $claims */
    private static function validateClaims(array $claims, string $issuer, string $clientId, LoginAttempt $attempt): void
    {
        $audience = $claims['aud'] ?? null;
        $authorizedParty = $claims['azp'] ?? $clientId;
        if (
            ($claims['iss'] ?? null) !== $issuer
            || ($audience !== $clientId && $audience !== [$clientId])
            || $authorizedParty !== $clientId
            || ($claims['nonce'] ?? null) !== $attempt->nonce
        ) {
            throw new OidcException('The identity token does not match this sign-in request.');
        }

        $now = time();
        $issued = $claims['iat'] ?? null;
        $expires = $claims['exp'] ?? null;
        if (!is_int($issued) || !is_int($expires) || $issued < $now - 300 || $issued > $now || $expires <= $now) {
            throw new OidcException('The identity token is no longer valid.');
        }
    }
}
