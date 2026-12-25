<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ImageApiTest extends WebTestCase
{
    /** @return iterable<array{string,string,int}> */
    public static function formats(): iterable
    {
        yield ['png', 'image/png', IMAGETYPE_PNG];
        yield ['jpg', 'image/jpeg', IMAGETYPE_JPEG];
        yield ['svg', 'image/svg+xml', 0];
    }

    #[DataProvider('formats')]
    public function testStyleRouteAndDefaultSize(string $format, string $mime, int $type): void
    {
        $client = self::createClient();
        $url = '/comet/avatar.' . $format . '?seed=person%2Btest%40example.test';
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', $mime);
        self::assertResponseNotHasHeader('Set-Cookie');
        $data = (string) $client->getResponse()->getContent();
        self::assertStringNotContainsString('example.test', $data);
        if ($type === 0) {
            self::assertStringContainsString('width="512" height="512"', $data);
            self::assertStringContainsString('viewBox="0 0 768 768"', $data);
        } else {
            $info = getimagesizefromstring($data);
            self::assertIsArray($info);
            self::assertSame([512, 512, $type], array_slice($info, 0, 3));
        }
        $etag = $client->getResponse()->getEtag();
        self::assertNotNull($etag);
        $client->request('GET', substr($url, strlen('/comet')));
        self::assertResponseIsSuccessful();
        self::assertSame($data, $client->getResponse()->getContent());
        self::assertSame($etag, $client->getResponse()->getEtag());
        $client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);
        $client->request('GET', $url . '&size=1024');
        self::assertResponseIsSuccessful();
        self::assertNotSame($etag, $client->getResponse()->getEtag());
    }

    public function testEmailSeedMatchesNormalizedDigestAndSinglePixelOutputIsValid(): void
    {
        $client = self::createClient();
        $client->request('GET', '/comet/avatar.svg?seed=' . rawurlencode(' Nova+Test@EXAMPLE.org '));
        self::assertResponseIsSuccessful();
        $image = $client->getResponse()->getContent();
        $digest = hash('md5', 'nova+test@example.org');
        $client->request('GET', '/avatar.svg?email_hash=' . $digest);
        self::assertResponseIsSuccessful();
        self::assertSame($image, $client->getResponse()->getContent());
        $client->request('GET', '/comet/avatar.svg?seed=' . $digest);
        self::assertResponseIsSuccessful();
        self::assertNotSame($image, $client->getResponse()->getContent());
        foreach (['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG] as $format => $type) {
            $client->request('GET', "/comet/avatar.$format?seed=0&size=1");
            self::assertResponseIsSuccessful();
            self::assertResponseHasHeader('ETag');
            $size = getimagesizefromstring((string) $client->getResponse()->getContent());
            self::assertIsArray($size);
            self::assertSame([1, 1, $type], array_slice($size, 0, 3));
        }
    }

    public function testEmptyAndMissingSeedsAreFreshAndNeverCached(): void
    {
        $client = self::createClient();
        foreach (['/comet/avatar.svg', '/avatar.png?seed=&size=42', '/comet/avatar.jpg?size=33'] as $url) {
            $client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $first = $client->getResponse()->getContent();
            self::assertResponseNotHasHeader('ETag');
            $policy = $client->getResponse()->headers->get('Cache-Control');
            self::assertStringContainsString('no-store', (string) $policy);
            $client->request('GET', $url);
            self::assertNotSame($first, $client->getResponse()->getContent());
        }
    }

    public function testUnregisteredStyleAndWrongExtensionAreNotFound(): void
    {
        $client = self::createClient();
        foreach (['/not-published/avatar.png?seed=hi', '/comet/avatar.gif'] as $path) {
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(404);
        }
    }
}
