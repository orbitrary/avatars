<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Orbitrary\Analemma\Account\EmailAvatar;
use Orbitrary\Analemma\Account\LoginAttempt;
use Orbitrary\Analemma\Account\OidcException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OidcProviderTest extends TestCase
{
    public function testAuthorizationRequestAndVerifiedCallbackUseTheSameAttempt(): void
    {
        $fixture = new OidcFixture();
        $provider = $fixture->provider();
        $attempt = LoginAttempt::start();
        $authorization = $provider->authorizationUrl($attempt);
        self::assertSame('/application/o/authorize/', parse_url($authorization, PHP_URL_PATH));
        $query = parse_url($authorization, PHP_URL_QUERY);
        self::assertIsString($query);
        parse_str($query, $parameters);
        self::assertSame(OidcFixture::CALLBACK, $parameters['redirect_uri']);
        self::assertSame('openid email', $parameters['scope']);
        self::assertSame($attempt->state, $parameters['state']);
        self::assertSame($attempt->nonce, $parameters['nonce']);
        self::assertSame('S256', $parameters['code_challenge_method']);
        self::assertSame($attempt->challenge(), $parameters['code_challenge']);
        self::assertStringNotContainsString('secret', $authorization);
        self::assertStringNotContainsString($attempt->verifier, $authorization);

        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email' => '  Quasar@Example.test '];
        $hash = $provider->authenticatedEmailHash('provider-code', $attempt, OidcFixture::ISSUER);
        self::assertSame(EmailAvatar::hash(OidcFixture::EMAIL), $hash);

        $options = $fixture->tokenResponse?->getRequestOptions() ?? [];
        $body = $options['body'] ?? null;
        $headers = $options['headers'] ?? null;
        self::assertIsString($body);
        self::assertIsArray($headers);
        self::assertContains(
            'Authorization: Basic ' . base64_encode(OidcFixture::CLIENT_ID . ':' . OidcFixture::CLIENT_SECRET),
            $headers,
        );
        parse_str($body, $exchange);
        self::assertSame($attempt->verifier, $exchange['code_verifier']);
        self::assertSame('provider-code', $exchange['code']);
        self::assertSame(OidcFixture::CALLBACK, $exchange['redirect_uri']);
        self::assertArrayNotHasKey('client_id', $exchange);
        self::assertArrayNotHasKey('client_secret', $exchange);
    }

    public function testUsesFormCredentialsWhenBasicIsNotAdvertised(): void
    {
        $fixture = new OidcFixture();
        $fixture->tokenAuthenticationMethods = ['client_secret_post'];
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;

        $fixture->provider()->authenticatedEmailHash('provider-code', $attempt, null);

        $body = $fixture->tokenResponse?->getRequestOptions()['body'] ?? null;
        self::assertIsString($body);
        parse_str($body, $exchange);
        self::assertSame(OidcFixture::CLIENT_ID, $exchange['client_id']);
        self::assertSame(OidcFixture::CLIENT_SECRET, $exchange['client_secret']);
    }

    public function testRejectsAnAuthentikIssuerMissingItsTrailingSlash(): void
    {
        $fixture = new OidcFixture();
        $provider = $fixture->provider(rtrim(OidcFixture::ISSUER, '/'));

        $this->expectException(OidcException::class);
        $this->expectExceptionMessage('The discovery document does not match the configured issuer.');
        $provider->authorizationUrl(LoginAttempt::start());
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('invalidClaims')]
    public function testRejectsInvalidOrUnverifiedClaims(array $claims): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = $claims;

        $this->expectException(OidcException::class);
        $fixture->provider()->authenticatedEmailHash('provider-code', $attempt, null);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidClaims(): iterable
    {
        yield 'issuer' => [['iss' => 'https://other.example.test']];
        yield 'audience' => [['aud' => 'other-client']];
        yield 'authorized party' => [['azp' => 'other-client']];
        yield 'nonce' => [['nonce' => 'different-login']];
        yield 'expired' => [['exp' => time() - 1]];
        yield 'Authentik default unverified email' => [['email_verified' => false]];
        yield 'verification as string' => [['email_verified' => 'true']];
    }

    public function testAcceptsACompleteVerifiedEmailFromUserInfo(): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email' => null, 'email_verified' => null];
        $fixture->userInfo = [
            'sub' => 'synthetic-user',
            'email' => OidcFixture::EMAIL,
            'email_verified' => true,
        ];

        self::assertSame(
            EmailAvatar::hash(OidcFixture::EMAIL),
            $fixture->provider()->authenticatedEmailHash('provider-code', $attempt, null),
        );
        $headers = $fixture->userInfoResponse?->getRequestOptions()['headers'] ?? null;
        self::assertIsArray($headers);
        self::assertContains('Authorization: Bearer synthetic-access-token', $headers);
    }

    public function testUserInfoCanProveOwnershipEvenWhenVerificationIsOptional(): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email_verified' => null];
        $fixture->userInfo = [
            'sub' => 'synthetic-user',
            'email' => OidcFixture::EMAIL,
            'email_verified' => true,
        ];
        $login = $fixture->provider(requireVerifiedEmail: '0')->authenticate('code', $attempt, null);
        self::assertTrue($login->verified);
        self::assertSame(OidcFixture::EMAIL, $login->email);
    }

    public function testAcceptsEmailInIdTokenWhenVerificationIsDisabled(): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email_verified' => false];

        self::assertSame(
            EmailAvatar::hash(OidcFixture::EMAIL),
            $fixture->provider(requireVerifiedEmail: '0')->authenticatedEmailHash('provider-code', $attempt, null),
        );
        self::assertNull($fixture->userInfoResponse);
    }

    public function testAcceptsEmailInMatchingUserInfoWhenVerificationIsDisabled(): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email' => null, 'email_verified' => null];
        $fixture->userInfo = ['sub' => 'synthetic-user', 'email' => OidcFixture::EMAIL];

        self::assertSame(
            EmailAvatar::hash(OidcFixture::EMAIL),
            $fixture->provider(requireVerifiedEmail: '0')->authenticatedEmailHash('provider-code', $attempt, null),
        );
    }

    /** @param array<string, mixed> $claims */
    #[DataProvider('invalidClaimsWithoutEmailVerification')]
    public function testStillRequiresMatchingIdentityAndEmailWhenVerificationIsDisabled(array $claims): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = $claims;

        $this->expectException(OidcException::class);
        $fixture->provider(requireVerifiedEmail: '0')->authenticatedEmailHash('provider-code', $attempt, null);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidClaimsWithoutEmailVerification(): iterable
    {
        yield 'missing email' => [['email' => null]];
        yield 'malformed email' => [['email' => 'not-an-email']];
        yield 'nonce' => [['nonce' => 'different-login']];
    }

    public function testKeepsVerificationRequiredWithAnUnexpectedSetting(): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email_verified' => false];

        $this->expectException(OidcException::class);
        $this->expectExceptionMessage('A verified email address is required.');
        $fixture->provider(requireVerifiedEmail: 'typo')->authenticatedEmailHash('provider-code', $attempt, null);
    }

    #[DataProvider('verificationModes')]
    public function testRejectsUserInfoForAnotherSubject(string $requireVerifiedEmail): void
    {
        $fixture = new OidcFixture();
        $attempt = LoginAttempt::start();
        $fixture->nonce = $attempt->nonce;
        $fixture->claims = ['email' => null, 'email_verified' => null];
        $fixture->userInfo = [
            'sub' => 'other-subject',
            'email' => OidcFixture::EMAIL,
            'email_verified' => true,
        ];

        $this->expectException(OidcException::class);
        $fixture->provider(requireVerifiedEmail: $requireVerifiedEmail)->authenticatedEmailHash(
            'provider-code',
            $attempt,
            null,
        );
    }

    /** @return iterable<string, array{string}> */
    public static function verificationModes(): iterable
    {
        yield 'verification required' => ['1'];
        yield 'verification disabled' => ['0'];
    }
}
