<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Orbitrary\Analemma\Web\PngRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class AvatarControllerTest extends WebTestCase
{
    public function testSeedReturnsAReusablePng(): void
    {
        $client = self::createClient();
        $url = '/avatar.png?seed=orb%C3%ADt%20%26%2B%2F%3F&size=173';
        $client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('Access-Control-Allow-Origin', '*');
        self::assertResponseHeaderSame('Cross-Origin-Resource-Policy', 'cross-origin');
        self::assertResponseNotHasHeader('Set-Cookie');
        $response = $client->getResponse();
        self::assertSame(0, $response->getMaxAge());
        $png = $response->getContent();
        self::assertIsString($png);
        $info = getimagesizefromstring($png);
        self::assertIsArray($info);
        self::assertSame([173, 173, IMAGETYPE_PNG], array_slice($info, 0, 3));

        $etag = $response->getEtag();
        self::assertNotNull($etag);
        $client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);
        self::assertResponseStatusCodeSame(304);
        self::assertSame('', $client->getResponse()->getContent());

        $client->request('HEAD', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('ETag', $etag);
        self::assertSame('', $client->getResponse()->getContent());
    }

    public function testUnknownEmailHashHasAnEmbeddableFallback(): void
    {
        $client = self::createClient();
        $client->request('GET', '/avatar.png?email_hash=' . hash('sha256', 'avatar-test@example.invalid'));
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertSame(0, $client->getResponse()->getMaxAge());
        self::assertResponseNotHasHeader('Set-Cookie');
    }

    public function testRenderingOutageReturnsAnUncacheableRetryResponse(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set('analemma.image_cache', new ArrayAdapter());
        self::getContainer()->set(PngRenderer::class, new PngRenderer('/nonexistent/analemma-resvg-test'));
        $url = '/avatar.png?seed=unavailable-renderer&size=173';

        $client->request('HEAD', $url);
        self::assertResponseIsSuccessful();
        self::assertSame('', $client->getResponse()->getContent());

        $client->request('GET', $url);
        self::assertResponseStatusCodeSame(503);
        self::assertResponseHeaderSame('Retry-After', '30');
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control') ?? '');
        self::assertResponseNotHasHeader('ETag');
    }

    #[DataProvider('invalidQueries')]
    public function testRejectsInvalidQueries(string $query): void
    {
        $client = self::createClient();
        $client->request('GET', '/avatar.png' . $query);
        self::assertResponseStatusCodeSame(400);
        self::assertResponseHeaderSame('Content-Type', 'text/plain; charset=UTF-8');
        self::assertStringContainsString('no-store', $client->getResponse()->headers->get('Cache-Control') ?? '');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidQueries(): iterable
    {
        yield 'two id types' => ['?seed=a&email_hash=' . str_repeat('a', 64)];
        yield 'array id' => ['?seed%5B%5D=a'];
        yield 'invalid encoding' => ['?seed=%FF'];
        yield 'control character' => ['?seed=foo%0A'];
        yield 'seed too large' => ['?seed=' . str_repeat('a', 4097)];
        yield 'raw email' => ['?email_hash=user%40example.invalid'];
        yield 'invalid digest size' => ['?email_hash=' . str_repeat('a', 48)];
        yield 'invalid digest characters' => ['?email_hash=' . str_repeat('z', 32)];
        yield 'oversized PNG' => ['?seed=a&size=1025'];
        yield 'undersized PNG' => ['?seed=a&size=0'];
        yield 'fractional size' => ['?seed=a&size=32.5'];
        yield 'array size' => ['?seed=a&size%5B%5D=32'];
    }
}
