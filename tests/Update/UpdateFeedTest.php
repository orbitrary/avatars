<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Update;

use Orbitrary\Analemma\Update\UpdateFeed;
use Orbitrary\Analemma\Update\UpdateResult;
use Orbitrary\Analemma\Version;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class UpdateFeedTest extends TestCase
{
    private const URL = 'https://updates.example.test/versions.json';

    public function testVisitorsShareChecksButTheFirstClickRevalidatesImmediately(): void
    {
        $automatic = new JsonMockResponse(['schema' => 1, 'projects' => (object) []], [
            'response_headers' => ['ETag: "empty"'],
        ]);
        $manual = self::release();
        $http = new MockHttpClient([$automatic, $manual]);
        $cache = new ArrayAdapter();
        $feed = new UpdateFeed($http, $cache, self::URL, 'dev');
        self::assertNull($feed->check()->notice);
        $query = 'Analemma__v' . (new Version())->number . '-dev';
        self::assertSame(self::URL . '?check=' . $query, $automatic->getRequestUrl());
        self::assertSame('GET', $automatic->getRequestMethod());
        self::assertSame(0, $automatic->getRequestOptions()['max_redirects']);

        $visitor = new UpdateFeed($http, $cache, self::URL, 'dev');
        self::assertNull($visitor->check()->notice);
        self::assertSame(1, $http->getRequestsCount());
        $result = $visitor->check(true);
        self::assertContains('If-None-Match: "empty"', $manual->getRequestOptions()['headers']);
        self::assertNotNull($result->checkedAt);
        self::assertSame(self::nextRelease('dev'), $result->notice?->version);
        self::assertSame('Release notes', $result->notice->changelog);
        self::assertNull($result->notice->download);
        self::assertEquals($result, $feed->check(true));
        self::assertEquals($result, $feed->check());
        self::assertSame(2, $http->getRequestsCount());
    }

    #[TestWith(['stable'])]
    #[TestWith([''])]
    public function testStableOmitsSuffixAndUsesOnlyTheStableChannel(string $channel): void
    {
        $response = self::release();
        $feed = new UpdateFeed(new MockHttpClient($response), new ArrayAdapter(), self::URL, $channel);
        $result = $feed->check();
        self::assertSame(self::URL . '?check=Analemma__v' . (new Version())->number, $response->getRequestUrl());
        self::assertNotNull($result->checkedAt);
        self::assertSame(self::nextRelease('stable'), $result->notice?->version);
        self::assertSame('https://example.test/download', $result->notice->download);
    }

    public function testMatchingAndUnpublishedVersionsDoNotTriggerAnUpdate(): void
    {
        $unknown = new JsonMockResponse([
            'schema' => 1, 'projects' => (object) [], 'error' => 'unknown_channel',
        ], ['http_code' => 404]);
        $http = new MockHttpClient([self::release((new Version())->number), $unknown]);
        $cache = new ArrayAdapter();
        foreach (['dev', 'preview'] as $channel) {
            $result = (new UpdateFeed($http, $cache, self::URL, $channel))->check();
            self::assertNotNull($result->checkedAt);
            self::assertNull($result->notice);
        }
        self::assertSame(2, $http->getRequestsCount());
    }

    #[TestWith([503, 'Unavailable'])]
    #[TestWith([200, '{invalid'])]
    #[TestWith([404, '{"schema":1,"projects":{},"error":"unknown_project"}'])]
    public function testFailedRefreshKeepsTheLastValidNotice(int $status, string $body): void
    {
        $http = new MockHttpClient([self::release(), new MockResponse($body, ['http_code' => $status])]);
        $feed = new UpdateFeed($http, new ArrayAdapter(), self::URL, 'dev');
        $previous = $feed->check();
        self::assertNotNull($previous->notice);
        $failed = $feed->check(true);
        self::assertNull($failed->checkedAt);
        self::assertEquals($previous->notice, $failed->notice);
        self::assertEquals($failed, $feed->check(true));
        self::assertSame(2, $http->getRequestsCount());
    }

    public function testConditionalRequestRetainsTheRelease(): void
    {
        $unchanged = new MockResponse('', ['http_code' => 304]);
        $http = new MockHttpClient([self::release(), $unchanged]);
        $feed = new UpdateFeed($http, new ArrayAdapter(), self::URL, 'dev');
        $previous = $feed->check();
        $result = $feed->check(true);
        self::assertContains('If-None-Match: "release"', $unchanged->getRequestOptions()['headers']);
        self::assertNotNull($result->checkedAt);
        self::assertEquals($previous->notice, $result->notice);
    }

    public function testChangingSourceIsolatesTheCacheAndRejectsOtherProjects(): void
    {
        $http = new MockHttpClient([self::release(), self::release(project: 'Asterism')]);
        $cache = new ArrayAdapter();
        $feed = new UpdateFeed($http, $cache, self::URL, 'dev');
        self::assertNotNull($feed->check()->notice);
        $other = new UpdateFeed($http, $cache, 'https://other.example.test/versions.json', 'dev');
        $invalid = $other->check();
        self::assertNull($invalid->checkedAt);
        self::assertNull($invalid->notice);
        self::assertSame(2, $http->getRequestsCount());
    }

    #[TestWith(['', 'dev'])]
    #[TestWith(['http://updates.example.test/versions.json', 'dev'])]
    #[TestWith([self::URL, 'bad&query'])]
    public function testInvalidSettingsPreventOutgoingRequests(string $url, string $channel): void
    {
        $http = new MockHttpClient();
        $feed = new UpdateFeed($http, new ArrayAdapter(), $url, $channel);
        self::assertFalse($feed->enabled());
        self::assertNull($feed->check()->checkedAt);
        self::assertNull($feed->check(true)->notice);
        self::assertSame(0, $http->getRequestsCount());
    }

    public function testAutomaticChecksWaitEightHoursOrFiveMinutesAfterFailure(): void
    {
        $now = time();
        $recent = new UpdateResult(null, $now - 600, manual: true, attemptedAt: $now - 600);
        self::assertTrue($recent->fresh(false));
        self::assertFalse($recent->fresh(true));
        self::assertFalse((new UpdateResult(null, attemptedAt: $now - 600))->fresh(false));
        self::assertFalse((new UpdateResult(null, $now - 28800, attemptedAt: $now - 28800))->fresh(false));
    }

    private static function nextRelease(string $channel): string
    {
        $major = (int) explode('.', (new Version())->number)[0] + 1;

        return $major . ($channel === 'dev' ? '.1.0' : '.0.0');
    }

    private static function release(?string $version = null, string $project = 'Analemma'): JsonMockResponse
    {
        $catalogue = [
            'project' => $project,
            'active' => true,
            'latest' => [
                'dev' => [
                    'version' => $version ?? self::nextRelease('dev'),
                    'changelog' => 'Release notes',
                    'download' => 'javascript:alert(1)',
                ],
                'stable' => ['version' => self::nextRelease('stable'), 'download' => 'https://example.test/download'],
            ],
        ];

        return new JsonMockResponse(['schema' => 1, 'projects' => ['example-id' => $catalogue]], [
            'response_headers' => ['ETag: "release"'],
        ]);
    }
}
