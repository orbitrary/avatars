<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Tests\Account;

use Orbitrary\Comet\Account\EmailAvatar;
use Orbitrary\Comet\Account\LoginAttempt;
use Orbitrary\Comet\Account\OidcException;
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
        $hash = $provider->verifiedEmailHash('provider-code', $attempt, OidcFixture::ISSUER);
        self::assertSame(EmailAvatar::hash(OidcFixture::EMAIL), $hash);

        parse_str($fixture->requestBody, $exchange);
        self::assertSame($attempt->verifier, $exchange['code_verifier']);
        self::assertSame('provider-code', $exchange['code']);
        self::assertSame(OidcFixture::CALLBACK, $exchange['redirect_uri']);
        self::assertSame(OidcFixture::CLIENT_ID, $exchange['client_id']);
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
        $fixture->provider()->verifiedEmailHash('provider-code', $attempt, null);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidClaims(): iterable
    {
        yield 'issuer' => [['iss' => 'https://other.example.test']];
        yield 'audience' => [['aud' => 'other-client']];
        yield 'authorized party' => [['azp' => 'other-client']];
        yield 'nonce' => [['nonce' => 'different-login']];
        yield 'expired' => [['exp' => time() - 1]];
        yield 'unverified' => [['email_verified' => false]];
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
            $fixture->provider()->verifiedEmailHash('provider-code', $attempt, null),
        );
    }

    public function testRejectsUserInfoForAnotherSubject(): void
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
        $fixture->provider()->verifiedEmailHash('provider-code', $attempt, null);
    }
}
