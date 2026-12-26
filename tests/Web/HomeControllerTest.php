<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    public function testTheGeneratorOffersTheImageUrlAndHtmlWithoutJavaScript(): void
    {
        $page = self::createClient()->request('GET', '/?seed=moon%26stars&format=svg&size=96');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('nav a[href="#integration"]');
        self::assertSelectorExists('figure#integration [data-generated-image]');
        self::assertSelectorExists('#integration figcaption textarea#image-url[readonly][aria-label="Image URL"]');
        self::assertSelectorTextSame(
            '#image-url + button[data-copy="image-url"][form="generator"][hidden]',
            'Copy link',
        );
        self::assertSelectorExists('#integration figcaption [data-generated-download][download]');
        self::assertSelectorExists('.explainer details:not([open]) #embed-code');
        self::assertSelectorExists('.explainer button[data-copy="embed-code"][form="generator"][hidden]');

        $url = $page->filter('#image-url')->text();
        self::assertStringEndsWith('/comet/avatar.svg?seed=moon%26stars&size=96', $url);
        self::assertSelectorTextSame(
            '#embed-code',
            '<img src="' . htmlspecialchars($url) . '" alt="Avatar" width="96" height="96">',
        );
    }

    public function testAnonymousPlaygroundWorksAsAGetForm(): void
    {
        $client = self::createClient();
        $home = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#explainer-title', 'How it works');
        self::assertResponseNotHasHeader('Set-Cookie');

        $seed = 'orbit <42> & café';
        $form = $home->selectButton('Generate avatar')->form();
        $page = $client->submit($form, ['seed' => $seed, 'size' => '147']);
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('seed', $seed);
        self::assertSelectorTextContains('[data-generated-size]', '147 × 147 PNG');
        $imagePath = $page->filter('[data-generated-image]')->attr('src');
        self::assertNotNull($imagePath);
        $shareUrl = $page->filter('#image-url')->text();
        self::assertSame('/comet/avatar.png', parse_url($imagePath, PHP_URL_PATH));
        self::assertSame('/comet/avatar.png', parse_url($shareUrl, PHP_URL_PATH));
        $query = parse_url($imagePath, PHP_URL_QUERY);
        self::assertIsString($query);
        self::assertSame($query, parse_url($shareUrl, PHP_URL_QUERY));
        parse_str($query, $parameters);
        self::assertSame(['seed' => $seed, 'size' => '147'], $parameters);
    }

    public function testEmptySeedKeepsTheEmbedRandomButDownloadsTheDisplayedPicture(): void
    {
        $client = self::createClient();
        $query = '/?format=jpg&seed=&size=147';
        $page = $client->request('GET', $query);
        $preview = $page->filter('[data-generated-image]')->attr('src');
        self::assertNotNull($preview);
        self::assertSame($preview, $page->filter('[data-generated-download]')->attr('href'));
        self::assertMatchesRegularExpression('~^/comet/avatar\.jpg\?seed=comet-[0-9a-f]{16}&size=147$~', $preview);
        self::assertSelectorTextContains('#image-url', 'avatar.jpg?seed=&size=147');
        self::assertSelectorTextContains('[data-generated-embed]', 'avatar.jpg?seed=&amp;size=147');
        $next = $client->request('GET', $query);
        self::assertNotSame($preview, $next->filter('[data-generated-image]')->attr('src'));
    }

    public function testInvalidGetFormShowsAnInlineError(): void
    {
        $client = self::createClient();
        $client->request('GET', '/?seed=orbit&size=1025');

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('[data-server-errors]', '1 to 1024 pixels');
        self::assertSelectorExists('[data-generator]');
        self::assertInputValueSame('seed', 'orbit');
    }

    public function testRandomSeedRedirectsToShareablePlayground(): void
    {
        $client = self::createClient();
        $home = $client->request('GET', '/');
        $form = $home->selectButton('Random seed')->form();
        $client->submit($form, ['seed' => '', 'size' => '147']);

        self::assertResponseStatusCodeSame(302);
        $location = $client->getResponse()->headers->get('Location');
        self::assertNotNull($location);
        self::assertSame('/', parse_url($location, PHP_URL_PATH));
        $query = parse_url($location, PHP_URL_QUERY);
        self::assertIsString($query);
        parse_str($query, $parameters);
        $seed = $parameters['seed'] ?? null;
        self::assertIsString($seed);
        self::assertMatchesRegularExpression('/\Acomet-[0-9a-f]{16}\z/', $seed);
        self::assertSame(['style' => 'comet', 'format' => 'png', 'seed' => $seed, 'size' => '147'], $parameters);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('seed', $seed);
        self::assertSelectorTextContains('[data-generated-size]', '147 × 147 PNG');
    }
}
