<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Configuration;

use Orbitrary\Analemma\Configuration\EndpointUrl;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EndpointUrlTest extends TestCase
{
    #[TestWith(['https://images.example.test:8443/group/people', true, true])]
    #[TestWith(['https://releases.example.test/feed?lang=en', true, false])]
    #[TestWith(['http://127.0.0.1:8000', false, true])]
    #[TestWith(['http://localhost:9000/gallery/', false, true])]
    #[TestWith(['http://[::1]:8000/login/callback', false, true])]
    #[TestWith(['http://localhost.example.test', false, false])]
    #[TestWith(['https://example.test:0', false, false])]
    #[TestWith(['https://user@example.test', false, false])]
    #[TestWith(['https://example.test/#section', false, false])]
    #[TestWith(['https://example.test/%zz', false, false])]
    #[TestWith(['//example.test/path', false, false])]
    #[TestWith(['', false, false])]
    public function testSiteAndRemoteEndpointRules(string $url, bool $https, bool $site): void
    {
        self::assertSame($https, EndpointUrl::https($url));
        self::assertSame($site, EndpointUrl::site($url));
    }
}
