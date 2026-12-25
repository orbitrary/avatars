<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Web;

use Orbitrary\Analemma\Configuration\Settings;
use Orbitrary\Analemma\Web\PngRenderer;
use Orbitrary\Comet\AvatarCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

final class PngRendererTest extends TestCase
{
    public function testRendersCatalogArtworkAtRequestedSize(): void
    {
        $binary = $_SERVER['ANALEMMA_RESVG_BINARY'] ?? Settings::DEFAULTS['ANALEMMA_RESVG_BINARY'];
        self::assertIsString($binary);
        $renderer = new PngRenderer($binary);
        $svg = AvatarCatalog::svg('test:comet');
        $png = $renderer->render($svg, 137);
        $info = getimagesizefromstring($png);

        self::assertIsArray($info);
        self::assertSame([137, 137, IMAGETYPE_PNG], array_slice($info, 0, 3));
        self::assertSame($png, $renderer->render($svg, 137));
    }

    #[DataProvider('unavailableBinaries')]
    public function testUnavailableBinaryReturnsServiceUnavailable(string $binary): void
    {
        $renderer = new PngRenderer($binary);

        $this->expectException(ServiceUnavailableHttpException::class);
        $renderer->render(AvatarCatalog::svg('test:comet'), 32);
    }

    /** @return iterable<string, array{string}> */
    public static function unavailableBinaries(): iterable
    {
        yield 'missing executable' => ['/nonexistent/analemma-resvg-test'];
        yield 'empty configuration' => [''];
    }
}
