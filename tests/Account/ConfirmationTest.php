<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Orbitrary\Analemma\Account\Accounts;
use Orbitrary\Analemma\Account\IdentityLinker;
use Orbitrary\Analemma\Account\ProviderLogin;
use Orbitrary\Analemma\Database;
use Symfony\Component\Mime\Email;

final class ConfirmationTest extends BrowserCase
{
    /** @var array<string, mixed> */
    private array $previous;

    protected function setUp(): void
    {
        $this->previous = $_ENV;
        $_ENV['MAILER_DSN'] = 'null://null';
        $_ENV['ANALEMMA_PUBLIC_URL'] = 'https://portraits.example.test/gallery/';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        $_ENV = $this->previous;
        parent::tearDown();
    }

    public function testFailedDeliveryLeavesNoAccountOrRedeemableChallenge(): void
    {
        $mailer = $this->createMock(\Symfony\Component\Mailer\MailerInterface::class);
        $mailer->expects(self::once())->method('send')->willThrowException(new \RuntimeException('Fixture error'));
        self::getContainer()->set(\Symfony\Component\Mailer\MailerInterface::class, $mailer);
        $this->register('de');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('[role="alert"]');
        self::assertStringNotContainsString('Fixture error', (string) $this->client->getResponse()->getContent());
        self::assertNull(self::service(Accounts::class)->email(self::EMAIL));
        self::assertSame(0, self::service(Database::class)->run('SELECT count(*) FROM confirmations')->fetchColumn());
    }

    public function testResendingReplacesTheOldLinkAndKeepsOnlyTheLatestRequest(): void
    {
        $this->register('de');
        $old = $this->confirmationLink(self::EMAIL);
        $this->register('de');
        $new = $this->confirmationLink(self::EMAIL);
        self::assertNotSame($old, $new);
        $this->client->request('GET', $old);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', $new);
        self::assertResponseIsSuccessful();
    }

    public function testRegistrationRequiresBothTheLinkAndPasswordInTheRequestedLanguage(): void
    {
        $this->register('de');
        self::assertResponseIsSuccessful();
        $url = $this->confirmationLink(self::EMAIL);
        self::assertStringContainsString('lang=de', $url);
        $accounts = self::service(Accounts::class);
        self::assertNull($accounts->email(self::EMAIL));
        $this->login();
        self::assertResponseStatusCodeSame(422);

        $page = $this->client->request('GET', $url);
        self::assertSelectorTextContains('h1', 'E-Mail-Adresse bestätigen');
        self::assertNull($accounts->email(self::EMAIL));
        $this->client->submit($page->filter('main form')->form(), ['password' => 'wrong']);
        self::assertResponseStatusCodeSame(422);
        self::assertNull($accounts->email(self::EMAIL));

        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('main form')->form(), ['password' => self::PASSWORD]);
        self::assertResponseRedirects('/login', 303);
        self::assertTrue($accounts->email(self::EMAIL)?->verified);
        $this->client->request('GET', $url);
        self::assertResponseStatusCodeSame(422);
        $this->login();
        self::assertResponseRedirects('/account', 303);
        $this->client->followRedirect();
        self::assertSelectorExists('html[lang=de]');
    }

    public function testRegistrationCanFollowTheBrowserForBothMailAndTheNewProfile(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'de-DE');
        $this->register('');
        $url = $this->confirmationLink(self::EMAIL);
        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('main form')->form(), ['password' => self::PASSWORD]);
        self::assertResponseRedirects('/login', 303);
        self::assertSame('', self::service(Accounts::class)->email(self::EMAIL)?->language);
    }

    public function testOldAddressKeepsWorkingUntilConfirmationAndAnExpiredLinkCannotBeUsed(): void
    {
        $accounts = self::service(Accounts::class);
        $user = $accounts->create(self::EMAIL, 'de', password_hash(self::PASSWORD, PASSWORD_DEFAULT), true);
        $this->login();
        $page = $this->client->request('GET', '/profile');
        $this->client->submit($page->selectButton('E-Mail-Adresse ändern')->form(), [
            'current' => self::PASSWORD,
            'email' => 'new@example.test',
        ]);
        self::assertResponseRedirects('/profile', 303);
        $url = $this->confirmationLink('new@example.test');
        self::assertSame($user->id, $accounts->email(self::EMAIL)?->id);
        self::assertNull($accounts->email('new@example.test'));
        $page = $this->client->request('GET', $url);
        self::assertNotNull($accounts->email(self::EMAIL));
        $this->client->submit($page->filter('main form')->form());
        self::assertResponseRedirects('/login', 303);
        self::assertNull($accounts->email(self::EMAIL));
        self::assertSame($user->id, $accounts->email('new@example.test')?->id);

        $this->register('de', 'expired@example.test');
        $expired = $this->confirmationLink('expired@example.test');
        self::service(Database::class)->run('UPDATE confirmations SET expires = 0');
        $this->client->request('GET', $expired);
        self::assertResponseStatusCodeSame(422);
        self::assertNull($accounts->email('expired@example.test'));
    }

    public function testLinkingUnverifiedSsoNeedsMailboxProofAndKeepsVerifiedLocalPassword(): void
    {
        $accounts = self::service(Accounts::class);
        $original = $accounts->create(self::EMAIL, 'de', password_hash(self::PASSWORD, PASSWORD_DEFAULT), true);
        $linker = self::service(IdentityLinker::class);
        $identity = new ProviderLogin('issuer-and-subject', self::EMAIL, false);
        self::assertNull($linker->signIn($identity, 'en'));
        $url = $this->confirmationLink(self::EMAIL);
        self::assertNull($accounts->provider($identity->key));
        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('main form')->form());
        self::assertResponseRedirects('/login', 303);

        $linked = $linker->signIn($identity, 'en');
        self::assertNotNull($linked);
        self::assertSame($original->id, $linked->id);
        self::assertTrue($accounts->accepts($linked, self::PASSWORD));
        self::assertEmailCount(0);
    }

    public function testLocalRegistrationCanAddAPasswordToTheSameVerifiedSsoAccount(): void
    {
        $accounts = self::service(Accounts::class);
        $user = $accounts->create(self::EMAIL, 'de', null, true, 'existing-provider');
        $this->register('de');
        self::assertResponseIsSuccessful();
        $url = $this->confirmationLink(self::EMAIL);
        self::assertFalse($accounts->find($user->id)?->hasPassword);
        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('main form')->form(), ['password' => self::PASSWORD]);
        self::assertResponseRedirects('/login', 303);
        $linked = $accounts->provider('existing-provider');
        self::assertSame($user->id, $linked?->id);
        self::assertTrue($linked->hasPassword);
        $this->login();
        self::assertResponseRedirects('/account', 303);
    }

    public function testPreviouslyUnverifiedProviderAccountRequiresProofOnceMailIsEnabled(): void
    {
        $accounts = self::service(Accounts::class);
        $user = $accounts->create(self::EMAIL, 'de', null, false, 'unverified-provider');
        $login = new ProviderLogin('unverified-provider', self::EMAIL, false);
        $linker = self::service(IdentityLinker::class);
        self::assertNull($linker->signIn($login, 'en'));
        $url = $this->confirmationLink(self::EMAIL);
        $page = $this->client->request('GET', $url);
        $this->client->submit($page->filter('main form')->form());
        self::assertResponseRedirects('/login', 303);
        self::assertSame($user->id, $linker->signIn($login, 'en')?->id);
        self::assertTrue($accounts->find($user->id)?->verified);
    }

    public function testTurningOffRegistrationAlsoBlocksPendingSignups(): void
    {
        $this->register('de');
        $url = $this->confirmationLink(self::EMAIL);
        $settings = self::service(\Orbitrary\Analemma\Configuration\Settings::class);
        try {
            $settings->save(['ANALEMMA_REGISTRATION' => '0']);
            $this->client->request('GET', '/register');
            self::assertResponseStatusCodeSame(404);
            $this->client->request('POST', '/register');
            self::assertResponseStatusCodeSame(404);
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(422);
            self::assertNull(self::service(Accounts::class)->email(self::EMAIL));
        } finally {
            $settings->save(['ANALEMMA_REGISTRATION' => '1']);
        }
    }

    public function testVerifiedSsoDoesNotSendConfirmationAndCanAddAPassword(): void
    {
        $fixture = new OidcFixture();
        self::getContainer()->set(\Orbitrary\Analemma\Account\OidcProvider::class, $fixture->provider());
        $this->client->request('GET', '/login/sso');
        $url = (string) $this->client->getResponse()->headers->get('Location');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        self::assertIsString($params['nonce']);
        self::assertIsString($params['state']);
        $fixture->nonce = $params['nonce'];
        $this->client->request('GET', '/login/callback?code=example&state=' . $params['state']);
        self::assertResponseRedirects('/account', 303);
        self::assertEmailCount(0);
        $page = $this->client->request('GET', '/profile');
        self::assertSelectorExists('input[name=email][disabled]');
        self::assertSelectorNotExists('input[name=current]');
        $this->client->submit($page->selectButton('Save password')->form(), [
            'password' => self::PASSWORD,
            'repeat' => self::PASSWORD,
        ]);
        self::assertResponseRedirects('/profile', 303);
        $this->logout();
        $this->login();
        self::assertResponseRedirects('/account', 303);
        $page = $this->client->request('GET', '/profile');
        $csrf = $page->filter('input[name="_token"]')->last()->attr('value');
        $this->client->request('POST', '/profile', [
            '_token' => $csrf,
            'action' => 'email',
            'email' => 'no-change@example.test',
            'current' => self::PASSWORD,
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
    }

    private function confirmationLink(string $address): string
    {
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertEmailAddressContains($email, 'To', $address);
        self::assertEmailHtmlBodyContains($email, 'Bestätige');
        self::assertEmailHtmlBodyContains($email, 'Orbitrary · Analemma');
        self::assertEmailHeaderSame($email, 'Subject', 'Bestätige deine E-Mail-Adresse für Analemma');
        self::assertEmailAddressContains($email, 'From', 'noreply@portraits.example.test');
        $html = $email->getHtmlBody();
        self::assertIsString($html);
        if (!preg_match('~href="https://portraits\.example\.test/gallery(/confirm\?[^"]+)"~', $html, $matches)) {
            self::fail('Expected the public confirmation URL.');
        }

        return html_entity_decode($matches[1]);
    }
}
