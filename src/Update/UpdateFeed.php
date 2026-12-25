<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Update;

use Orbitrary\Analemma\Configuration\EndpointUrl;
use Orbitrary\Analemma\Version;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Share the public release check across visitors. Only the installed build and channel leave the site. */
final readonly class UpdateFeed
{
    private const MAX_BYTES = 2_097_152;

    private ?UpdateCheck $build;

    public function __construct(
        private HttpClientInterface $http,
        private CacheInterface $cache,
        private string $url,
        string $channel,
        Version $installed = new Version(),
    ) {
        $this->build = UpdateCheck::forBuild($installed->number, $channel);
    }

    public function enabled(): bool
    {
        return $this->build !== null && EndpointUrl::https($this->url);
    }

    /** A manual click bypasses an automatic check, but shares a recent manual result. */
    public function check(bool $manual = false): UpdateResult
    {
        $build = $this->build;
        if ($build === null || !$this->enabled()) {
            return new UpdateResult(null);
        }

        $key = 'analemma.updates.' . hash('sha256', $this->url . "\0" . $build->parameter());
        try {
            $refresh = function (ItemInterface $item, bool &$save) use ($build, $manual): UpdateResult {
                $previous = $item->get();
                if ($previous instanceof UpdateResult && $previous->fresh($manual)) {
                    $save = false;

                    return $previous;
                }

                // Keep the snapshot across refreshes for conditional requests and outages.
                $item->expiresAfter(7 * 86400);

                return $this->refresh($build, $previous, $manual);
            };

            $result = $this->cache->get($key, $refresh, 0.0);
            if ($result->fresh($manual)) {
                return $result;
            }

            return $this->cache->get($key, $refresh, INF);
        } catch (\Exception) {
            // A cache failure must leave the generator usable.
            return new UpdateResult(null);
        }
    }

    private function refresh(UpdateCheck $build, ?UpdateResult $previous, bool $manual): UpdateResult
    {
        $notice = $previous?->notice;
        $etag = $previous?->etag;
        try {
            [$notice, $etag] = $this->fetch($build, $notice, $etag);
            $checkedAt = time();
        } catch (ExceptionInterface | \UnexpectedValueException | \JsonException) {
            $checkedAt = null;
        }

        return new UpdateResult($notice, $checkedAt, $etag, $manual);
    }

    /** @return array{?UpdateNotice, ?string} An empty result can also be revalidated. */
    private function fetch(UpdateCheck $check, ?UpdateNotice $previous, ?string $etag): array
    {
        $headers = ['Accept' => 'application/json'];
        if (null !== $etag) {
            $headers['If-None-Match'] = $etag;
        }
        $response = $this->http->request('GET', $this->url, [
            'query' => ['check' => $check->parameter()],
            'headers' => $headers, 'max_redirects' => 0, 'timeout' => 2, 'max_duration' => 2, 'buffer' => false,
        ]);
        $status = $response->getStatusCode();
        if (304 === $status && null !== $etag) {
            return [$previous, $etag];
        }
        if (200 !== $status && 404 !== $status) {
            $response->cancel();
            throw new \UnexpectedValueException('Update feed unavailable.');
        }

        $tag = $response->getHeaders(false)['etag'][0] ?? '';
        $validator = preg_match('/\A(?:W\/)?"[\x21\x23-\x7e]{0,255}"\z/', $tag) ? $tag : null;

        return [$check->parse($this->read($response), $status), $validator];
    }

    /** Enforce the limit on decoded bytes even for compressed responses without a length header. */
    private function read(ResponseInterface $response): string
    {
        $json = '';
        foreach ($this->http->stream($response) as $chunk) {
            $json .= $chunk->getContent();
            if (strlen($json) > self::MAX_BYTES) {
                $response->cancel();
                throw new \UnexpectedValueException('Update feed too large.');
            }
        }

        return $json;
    }
}
