<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Orbitrary\Analemma\Update\UpdateFeed;
use Orbitrary\Analemma\Version;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class VersionTest extends WebTestCase
{
    public function testTheFooterShowsTheNumericVersionEvenWhenChecksAreDisabled(): void
    {
        $client = self::createClient();
        $version = (new Version())->number;
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/D', $version);
        $client->request('GET', '/');
        self::assertSelectorTextSame('footer .footer-version', 'Analemma v' . $version);
        self::assertSelectorNotExists('[data-update-form]');
    }

    public function testFooterCheckKeepsThePortraitAndEscapesReleaseNotes(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $version = (new Version())->number;
        $newer = ((int) explode('.', $version)[0] + 1) . '.0.0';
        $release = [
            'version' => $newer,
            'changelog' => '<img src="https://example.test/remote">',
            'download' => 'https://example.test/download',
        ];
        $empty = new JsonMockResponse(['schema' => 1, 'projects' => (object) []]);
        $update = new JsonMockResponse(['schema' => 1, 'projects' => ['a' => [
            'project' => 'Analemma',
            'active' => true,
            'latest' => ['dev' => $release],
        ]]]);
        $http = new MockHttpClient([$empty, $update]);
        self::getContainer()->set(UpdateFeed::class, new UpdateFeed(
            $http,
            new ArrayAdapter(),
            'https://updates.example.test/versions.json',
            'dev',
        ));

        $page = $client->request('GET', '/?lang=de&seed=Mond%20%26%20Stern&size=147');
        self::assertSelectorTextSame('button.footer-version', 'Analemma v' . $version);
        self::assertSelectorNotExists('#updates');
        self::assertSame(1, $http->getRequestsCount());

        $client->submit($page->filter('button.footer-version')->form());
        self::assertResponseIsSuccessful();
        self::assertInputValueSame('seed', 'Mond & Stern');
        self::assertInputValueSame('size', '147');
        self::assertSelectorTextContains('#update-title', "Analemma v$newer ist verfügbar");
        self::assertSelectorTextContains('.update-feedback', 'UTC');
        self::assertSelectorTextSame('.release-notes', $release['changelog']);
        self::assertSelectorNotExists('.release-notes img');
        self::assertSelectorExists('.update-notice a[href="https://example.test/download"]');
        self::assertSame(2, $http->getRequestsCount());
    }
}
