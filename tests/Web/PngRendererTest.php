<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Tests\Web;

use Orbitrary\Comet\AvatarCatalog;
use Orbitrary\Comet\Web\PngRenderer;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class PngRendererTest extends TestCase
{
    public function testRendersCatalogArtworkAtRequestedSize(): void
    {
        $binary = $_SERVER['AVATAR_RESVG_BINARY'];
        self::assertIsString($binary);
        $renderer = new PngRenderer($binary);
        $svg = AvatarCatalog::svg('test:comet');
        $png = $renderer->render($svg, 137);
        $info = getimagesizefromstring($png);

        self::assertIsArray($info);
        self::assertSame([137, 137, IMAGETYPE_PNG], array_slice($info, 0, 3));
        self::assertSame($png, $renderer->render($svg, 137));
    }

    public function testMissingBinaryReturnsServiceUnavailable(): void
    {
        $renderer = new PngRenderer('/nonexistent/avatars-resvg-test');

        $this->expectException(ServiceUnavailableHttpException::class);
        $renderer->render(AvatarCatalog::svg('test:comet'), 32);
    }
}
