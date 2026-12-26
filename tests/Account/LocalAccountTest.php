<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Orbitrary\Analemma\Account\Accounts;
use Orbitrary\Analemma\Account\IdentityLinker;
use Orbitrary\Analemma\Account\OidcException;
use Orbitrary\Analemma\Account\ProviderLogin;
use Orbitrary\Analemma\Account\User;

final class LocalAccountTest extends BrowserCase
{
    public function testRegistrationWithoutMailerAndProfileChanges(): void
    {
        $this->register('de');
        self::assertResponseRedirects('/account', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Dein Avatar');
        self::assertSelectorTextSame('#account-url', 'http://localhost/avatar.png?seed=quasar@example.test');
        $page = $this->client->request('GET', '/profile');
        self::assertSelectorExists('input[name="email"]:not([disabled])');
        $this->client->submit($page->selectButton('Sprache speichern')->form(), ['language' => 'en']);
        self::assertResponseRedirects('/profile', 303);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Profile');
        $this->client->submit($page->selectButton('Change email address')->form(), [
            'current' => self::PASSWORD,
            'email' => 'new@example.test',
        ]);
        self::assertResponseRedirects('/profile', 303);
        $page = $this->client->followRedirect();
        self::assertInputValueSame('email', 'new@example.test');
        $password = 'changed-fixture-password';
        $this->client->submit($page->selectButton('Save password')->form(), [
            'current' => self::PASSWORD,
            'password' => $password,
            'repeat' => $password,
        ]);
        self::assertResponseRedirects('/profile', 303);
        $this->logout();
        $this->login('new@example.test');
        self::assertResponseStatusCodeSame(422);
        $this->login('new@example.test', $password);
        self::assertResponseRedirects('/account', 303);
    }

    public function testBrowserLanguageRemainsDynamicUntilTheUserChoosesAPreference(): void
    {
        $this->register('');
        self::assertResponseRedirects('/account', 303);
        $this->client->request('GET', '/account', server: ['HTTP_ACCEPT_LANGUAGE' => 'de-DE']);
        self::assertSelectorExists('html[lang=de]');
        $this->client->request('GET', '/account', server: ['HTTP_ACCEPT_LANGUAGE' => 'zz-ZZ']);
        self::assertSelectorExists('html[lang=en]');

        $profile = $this->client->request('GET', '/profile');
        $this->client->submit($profile->selectButton('Save language')->form(), ['language' => 'de']);
        $this->client->request('GET', '/account', server: ['HTTP_ACCEPT_LANGUAGE' => 'en-US']);
        self::assertSelectorExists('html[lang=de]');
    }

    public function testSeedPreviewAndUniqueAliasMatchAcrossRequests(): void
    {
        $this->register();
        $page = $this->client->followRedirect();
        $form = $page->selectButton('Save avatar')->form();
        $url = '/comet/avatar.svg?seed=Quasar%40EXAMPLE.test';
        $before = $this->image($url);
        $this->client->request('GET', '/account/preview?seed=made-up');
        $preview = $this->client->getResponse()->getContent();
        $this->client->submit($form, ['seed' => 'made-up', 'alias' => 'Orbit']);
        self::assertResponseRedirects('/account?status=saved', 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('#account-url', '/avatar.png?seed=orbit');
        $after = $this->image($url);
        self::assertNotSame($before, $after);
        self::assertSame($after, $this->image('/comet/avatar.svg?seed=orbit'));
        self::assertSame($after, $this->image('/comet/avatar.svg?seed=made-up'));
        self::assertSame($preview, $this->image('/comet/avatar.png?seed=orbit', 'image/png'));
        $this->logout();
        $this->register(email: 'another@example.test');
        $page = $this->client->followRedirect();
        $this->client->submit($page->selectButton('Save avatar')->form(), ['alias' => 'ORBIT', 'seed' => 'other']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'alias is taken');
        self::assertSame($after, $this->image($url));
    }

    public function testAuthentikMailHashFollowsAnAccountAndChangesWithItsEmail(): void
    {
        $raw = '/comet/avatar.svg?seed=' . self::EMAIL;
        $authentik = '/comet/avatar.svg?email_hash=' . hash('md5', self::EMAIL);
        $old = $this->image($raw);
        $this->client->request('HEAD', $authentik);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/svg+xml');
        self::assertSame($old, $this->image($authentik));

        $this->register();
        $page = $this->client->followRedirect();
        self::assertSame($old, $this->image($authentik));
        $this->client->submit($page->selectButton('Save avatar')->form(), ['seed' => 'example-constellation']);
        $changed = $this->image($raw);
        self::assertNotSame($old, $changed);
        self::assertSame($changed, $this->image($authentik));
        self::assertSame($changed, $this->image('/avatar.svg?email_hash=' . hash('sha256', self::EMAIL)));

        $profile = $this->client->request('GET', '/profile');
        $this->client->submit($profile->selectButton('Change email address')->form(), [
            'current' => self::PASSWORD,
            'email' => 'new@example.test',
        ]);
        self::assertSame($old, $this->image($authentik));
        self::assertSame($changed, $this->image('/comet/avatar.svg?email_hash=' . hash('md5', 'new@example.test')));
    }

    public function testBootstrapIsSingleUseAndVerifiedSsoKeepsLocalAdminAccess(): void
    {
        $this->setupAdmin();
        self::assertSelectorTextContains('h1', 'Administration');
        self::assertSelectorExists('#ANALEMMA_DB_PATH[disabled]');
        self::assertSelectorExists('#APP_SECRET[disabled][value=""]');
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString((string) $_SERVER['APP_SECRET'], $html);
        $this->logout();
        $this->login(password: (string) $_SERVER['APP_SECRET']);
        self::assertResponseStatusCodeSame(422);

        $identity = new ProviderLogin('test-subject', self::EMAIL, true);
        $user = self::service(IdentityLinker::class)->signIn($identity, 'en');
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->admin);
        self::assertTrue($user->hasPassword);
        $this->login();
        self::assertResponseRedirects('/admin', 303);
        $this->client->request('GET', '/profile');
        self::assertSelectorExists('input[name="email"][disabled]');
        $this->expectException(OidcException::class);
        $unverified = new ProviderLogin('test-subject', self::EMAIL, false);
        self::service(IdentityLinker::class)->signIn($unverified, 'en');
    }

    public function testUnverifiedAccountCannotKeepAPreclaimedPasswordOnLink(): void
    {
        $this->register();
        $linker = self::service(IdentityLinker::class);
        $accounts = self::service(Accounts::class);
        $before = $accounts->email(self::EMAIL);
        self::assertNotNull($before);
        try {
            $linker->signIn(new ProviderLogin('provider', self::EMAIL, false), 'en');
            self::fail('Unverified SSO must not take over a local account.');
        } catch (OidcException) {
            self::assertNull($accounts->provider('provider'));
        }

        $user = $linker->signIn(new ProviderLogin('provider', self::EMAIL, true), 'en');
        self::assertNotNull($user);
        self::assertSame($before->id, $user->id);
        self::assertFalse($user->hasPassword);
        $this->client->request('GET', '/profile');
        self::assertResponseRedirects('/login', 303);
        $changed = $linker->signIn(new ProviderLogin('provider', 'moved@example.test', true), 'de');
        self::assertSame($user->id, $changed?->id);
        self::assertNull($accounts->email(self::EMAIL));
    }

    public function testSsoOnlyAccountCannotBeClaimedViaRegistrationWithoutAMailer(): void
    {
        $accounts = self::service(Accounts::class);
        $user = $accounts->create(self::EMAIL, 'en', null, true, 'verified-provider');
        $this->register();
        self::assertResponseStatusCodeSame(422);
        self::assertFalse($accounts->find($user->id)?->hasPassword);
        $this->login();
        self::assertResponseStatusCodeSame(422);
    }

    public function testProtectedRoutesAndPostTokens(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login', 303);
        $this->client->request('POST', '/register', ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(403);
        $this->login(password: (string) $_SERVER['APP_SECRET']);
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login', 303);
        $this->register();
        $this->client->request('GET', '/admin/styles/pilot/download');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/styles/sprout/preview');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/admin/styles', ['action' => 'delete', 'previous' => 'comet']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/profile', ['action' => 'language', 'language' => 'de']);
        self::assertResponseStatusCodeSame(403);
    }
}
