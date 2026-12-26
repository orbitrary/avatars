<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;

final class LocalizationTest extends WebTestCase
{
    public function testLanguageSwitcherListsEachCatalogueByItsNativeName(): void
    {
        self::createClient()->request('GET', '/');
        $catalogues = glob(dirname(__DIR__, 2) . '/translations/messages.*.yaml');
        self::assertIsArray($catalogues);
        foreach ($catalogues as $file) {
            $locale = substr(basename($file, '.yaml'), strlen('messages.'));
            $name = (new YamlFileLoader())->load($file, $locale)->get('language.name');
            $tag = str_replace('_', '-', $locale);
            self::assertSelectorTextContains("a[hreflang=\"$tag\"]", $name);
        }
    }

    public function testLanguageNegotiationDoesNotStartASession(): void
    {
        $client = self::createClient();
        $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'de-DE,en;q=0.5']);
        self::assertResponseHeaderSame('Content-Language', 'de');
        self::assertSelectorExists('html[lang="de"]');
        self::assertSelectorTextContains('#explainer-title', 'So funktioniert');
        self::assertResponseNotHasHeader('Set-Cookie');

        $client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'zz-ZZ']);
        self::assertSelectorExists('html[lang="en"]');
        self::assertResponseNotHasHeader('Set-Cookie');
    }

    public function testLanguageSwitcherKeepsPortraitAndRemembersExplicitChoice(): void
    {
        $client = self::createClient();
        $english = $client->request('GET', '/?seed=orb%C3%ADt%20%26%2B&size=147');
        $image = $english->filter('[data-generated-image]')->attr('src');
        $german = $client->click($english->filter('a[hreflang="de"]')->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="de"]');
        self::assertBrowserCookieValueSame('ANALEMMA_LANG', 'de');
        self::assertBrowserNotHasCookie('MOCKSESSID');
        self::assertInputValueSame('seed', 'orbít &+');
        self::assertInputValueSame('size', '147');
        self::assertSame($image, $german->filter('[data-generated-image]')->attr('src'));

        $client->request('GET', '/?size=1025', server: ['HTTP_ACCEPT_LANGUAGE' => 'en']);
        self::assertResponseStatusCodeSame(400);
        self::assertSelectorExists('html[lang="de"]');
        self::assertSelectorTextContains('[data-server-errors]', '1 und 1024 Pixel');

        $client->request('GET', '/?lang=en', server: ['HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::assertSelectorExists('html[lang="en"]');
        self::assertBrowserCookieValueSame('ANALEMMA_LANG', 'en');
    }

    public function testInvalidLocaleIsIgnored(): void
    {
        $client = self::createClient();
        foreach (['/?lang=invalid', '/?lang%5B%5D=de'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            self::assertSelectorExists('html[lang="en"]');
            self::assertResponseNotHasHeader('Set-Cookie');
        }
    }

    public function testPngRevalidationIsIndependentOfThePageLanguage(): void
    {
        $client = self::createClient();
        $url = '/avatar.png?seed=localization-check&size=73';
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseNotHasHeader('Content-Language');
        $etag = $client->getResponse()->getEtag();
        self::assertNotNull($etag);

        $client->request('GET', '/?lang=de');
        $client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag, 'HTTP_ACCEPT_LANGUAGE' => 'de']);
        self::assertResponseStatusCodeSame(304);
        self::assertResponseNotHasHeader('Set-Cookie');

        $client->request('GET', '/avatar.png?seed=orbit&size=1025');
        self::assertResponseStatusCodeSame(400);
        self::assertResponseHeaderSame('Content-Language', 'de');
        self::assertStringContainsString('1 und 1024 Pixel', (string) $client->getResponse()->getContent());
        self::assertResponseNotHasHeader('Set-Cookie');
    }
}
