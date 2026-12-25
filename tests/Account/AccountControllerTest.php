<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Account;

use Orbitrary\Analemma\Account\EmailAvatar;
use Orbitrary\Analemma\Account\OidcProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AccountControllerTest extends WebTestCase
{
    public function testVerifiedAccountCanEditAndResetItsPublicPng(): void
    {
        $client = self::createClient();
        $provider = new OidcFixture();
        $state = $this->startLogin($client, $provider);
        $session = $this->sessionId($client);

        $client->request('GET', '/login/callback?code=mock-code&state=' . $state);
        self::assertResponseRedirects('/account', 303);
        self::assertNotSame($session, $this->sessionId($client));
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Your avatar');
        $form = $client->getCrawler()->selectButton('Save avatar')->form();
        $url = '/avatar.png?email_hash=' . EmailAvatar::hash(OidcFixture::EMAIL);
        $original = $this->png($client, $url);
        $otherUrl = '/avatar.png?email_hash=' . EmailAvatar::hash('other@example.test');
        $otherAvatar = $this->png($client, $otherUrl);

        $client->request('POST', '/account', ['palette' => 'midnight']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($original, $this->png($client, $url));

        $client->submit($form, ['palette' => 'midnight', 'face' => 'face-20']);
        self::assertResponseRedirects('/account?status=saved', 303);
        $client->followRedirect();
        $reset = $client->getCrawler()->selectButton('Reset to generated avatar')->form();
        $logout = $client->getCrawler()->selectButton('Sign out')->form();
        $changed = $this->png($client, $url);
        self::assertNotSame($original, $changed);
        self::assertSame($otherAvatar, $this->png($client, $otherUrl));
        self::assertSame($changed, $this->png($client, '/account/preview?palette=midnight&face=face-20'));

        $client->submit($reset);
        self::assertResponseRedirects('/account?status=reset', 303);
        self::assertSame($original, $this->png($client, $url));
        $client->submit($logout);
        self::assertResponseRedirects('/', 303);
        $client->request('GET', '/account/preview');
        self::assertResponseStatusCodeSame(403);
    }

    public function testLanguageChoiceSurvivesSignInAndUsesStableOptionIds(): void
    {
        $client = self::createClient();
        $state = $this->startLogin($client, new OidcFixture(), 'de');
        $client->request('GET', '/login/callback?code=mock-code&state=' . $state);
        $client->followRedirect();
        self::assertSelectorTextContains('h1', 'Dein Avatar');
        self::assertSelectorTextContains('option[value="midnight"]', 'Mitternacht');

        $form = $client->getCrawler()->selectButton('Avatar speichern')->form();
        $client->submit($form, ['palette' => 'midnight']);
        $client->followRedirect();
        self::assertSelectorTextContains('.notice--success', 'Dein Avatar wurde gespeichert.');
        $client->click($client->getCrawler()->filter('a[hreflang="en"]')->link());
        self::assertSelectorTextContains('h1', 'Your avatar');
        self::assertSelectorTextContains('option[selected][value="midnight"]', 'Midnight');
    }

    public function testInvalidStateIsRejectedAndCannotBeReused(): void
    {
        $client = self::createClient();
        $provider = new OidcFixture();
        $state = $this->startLogin($client, $provider, 'de');

        $client->request('GET', '/login/callback?code=mock-code&state=invalid-state');
        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('[role="alert"]', 'Die Anmeldeanfrage ist abgelaufen');
        self::assertSelectorNotExists('a[href*="mock-code"], a[href*="invalid-state"]');
        $client->request('GET', '/login/callback?code=mock-code&state=' . $state);
        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $provider->exchanges);
    }

    private function startLogin(KernelBrowser $client, OidcFixture $fixture, string $locale = 'en'): string
    {
        $client->disableReboot();
        self::getContainer()->set(OidcProvider::class, $fixture->provider());
        $client->request('GET', '/?lang=' . $locale);
        $client->request('GET', '/login/sso');
        self::assertResponseStatusCodeSame(302);
        $location = $client->getResponse()->headers->get('Location');
        self::assertIsString($location);
        $query = parse_url($location, PHP_URL_QUERY);
        self::assertIsString($query);
        parse_str($query, $parameters);
        self::assertIsString($parameters['nonce']);
        self::assertIsString($parameters['state']);
        $fixture->nonce = $parameters['nonce'];

        return $parameters['state'];
    }

    private function png(KernelBrowser $client, string $url): string
    {
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        $image = $client->getResponse()->getContent();
        self::assertIsString($image);

        return $image;
    }

    private function sessionId(KernelBrowser $client): string
    {
        $cookie = $client->getCookieJar()->get('MOCKSESSID');
        self::assertNotNull($cookie);

        return $cookie->getValue();
    }
}
