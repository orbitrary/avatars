<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Tests\Web;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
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
        $pngUrl = $page->filter('#png-url')->text();
        self::assertSame('/avatar.png', parse_url($imagePath, PHP_URL_PATH));
        self::assertSame('/avatar.png', parse_url($pngUrl, PHP_URL_PATH));
        $query = parse_url($imagePath, PHP_URL_QUERY);
        self::assertIsString($query);
        self::assertSame($query, parse_url($pngUrl, PHP_URL_QUERY));
        parse_str($query, $parameters);
        self::assertSame(['seed' => $seed, 'size' => '147'], $parameters);
    }

    public function testInvalidGetFormShowsAnInlineError(): void
    {
        $client = self::createClient();
        $client->request('GET', '/?seed=orbit&size=769');

        self::assertResponseStatusCodeSame(400);
        self::assertSelectorTextContains('[data-server-errors]', '32 to 768 pixels');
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
        self::assertSame(['seed' => $seed, 'size' => '147'], $parameters);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('seed', $seed);
        self::assertSelectorTextContains('[data-generated-size]', '147 × 147 PNG');
    }
}
