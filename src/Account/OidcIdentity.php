<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Account;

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

    /** Verified claims still matter for account linking when a new identity may sign in without one. */
    public function needsUserInfo(): bool
    {
        return $this->email === null || $this->emailVerified === null;
    }

    /** @param array<array-key, mixed> $userInfo */
    public function login(string $issuer, array $userInfo, bool $requireVerifiedEmail): ProviderLogin
    {
        $email = $this->resolveEmail($userInfo, $requireVerifiedEmail);
        $verified = $this->emailVerified === true && $email === $this->email;
        if ($this->emailVerified !== false && ($userInfo['sub'] ?? null) === $this->subject) {
            $verified = $verified || (($userInfo['email_verified'] ?? null) === true
                && ($userInfo['email'] ?? null) === $email);
        }
        try {
            return new ProviderLogin(
                hash('sha256', $issuer . "\0" . $this->subject),
                EmailAvatar::normalize($email),
                $verified,
            );
        } catch (InvalidArgumentException) {
            throw new OidcException('The provider returned an unsupported email address.');
        }
    }

    /** @param array<array-key, mixed> $userInfo */
    private function resolveEmail(array $userInfo, bool $requireVerifiedEmail): string
    {
        if (is_string($this->email) && (!$requireVerifiedEmail || $this->emailVerified === true)) {
            return $this->email;
        }

        $email = $userInfo['email'] ?? null;
        $userInfoVerified = $this->emailVerified !== false && ($userInfo['email_verified'] ?? null) === true;
        if (
            ($userInfo['sub'] ?? null) === $this->subject
            && (!$requireVerifiedEmail || $userInfoVerified)
            && is_string($email)
            && ($this->email === null || $this->email === $email)
        ) {
            return $email;
        }

        throw new OidcException(
            $requireVerifiedEmail ? 'A verified email address is required.' : 'An email address is required.',
        );
    }

    /**
     * @param array<array-key, mixed> $jwks
     * @return non-empty-array<array-key, \Firebase\JWT\Key>
     */
    private static function signingKeys(array $jwks): array
    {
        $keys = [];
        foreach (is_array($jwks['keys'] ?? null) ? $jwks['keys'] : [] as $key) {
            if (!is_array($key) || ($key['use'] ?? 'sig') !== 'sig') {
                continue;
            }

            $algorithm = match ($key['kty'] ?? null) {
                'RSA' => 'RS256',
                'EC' => match ($key['crv'] ?? null) {
                    'P-256' => 'ES256',
                    'P-384' => 'ES384',
                    default => null,
                },
                default => null,
            };
            if ($algorithm !== null && ($key['alg'] ?? $algorithm) === $algorithm) {
                $key['alg'] = $algorithm;
                $keys[] = $key;
            }
        }

        try {
            $parsed = JWK::parseKeySet(['keys' => $keys]);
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
