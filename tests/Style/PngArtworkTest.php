<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\PngArtwork;
use Orbitrary\Analemma\Style\SvgArtwork;
use Orbitrary\Analemma\Web\ImageRenderer;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PngArtworkTest extends TestCase
{
    /**
     * @param positive-int $width
     * @param positive-int $height
     */
    private static function picture(int $width = 4, int $height = 4): string
    {
        $bitmap = imagecreatetruecolor($width, $height);
        self::assertNotFalse($bitmap);
        imagealphablending($bitmap, false);
        imagesavealpha($bitmap, true);
        imagefill($bitmap, 0, 0, 0x44123456);

        return ImageRenderer::encode($bitmap, 'png');
    }

    private static function chunk(string $name, string $data): string
    {
        return pack('N', strlen($data)) . $name . $data . pack('N', crc32($name . $data));
    }

    public function testTheImporterDropsMetadataAndPreservesTransparency(): void
    {
        $source = self::picture();
        $extra = self::chunk('tEXt', "Description\0synthetic test metadata");
        $original = substr_replace($source, $extra, 33, 0) . 'trailing data';
        $safe = PngArtwork::clean($original);
        self::assertSame($safe, PngArtwork::clean($safe));
        self::assertStringNotContainsString('metadata', $safe);
        self::assertStringNotContainsString('trailing', $safe);
        $image = imagecreatefromstring($safe);
        self::assertNotFalse($image);
        self::assertSame(0x44123456, imagecolorat($image, 2, 2));
    }

    public function testInvalidBitmapsAreRejected(): void
    {
        $source = self::picture();
        $animation = self::chunk('acTL', pack('NN', 2, 0));
        $bad = [
            self::picture(5, 6), self::picture(1025, 1025), $source . str_repeat(' ', PngArtwork::MAX_BYTES),
            substr_replace($source, $animation, 33, 0), substr($source, 0, -1), substr_replace($source, '0', 29, 1),
            substr_replace($source, pack('N', 0xffffffff), 33, 4), 'invalid',
        ];
        foreach ($bad as $bitmap) {
            try {
                PngArtwork::clean($bitmap);
                self::fail('Unexpected valid image.');
            } catch (InvalidArgumentException $exception) {
                self::assertSame('error.png', $exception->getMessage());
            }
        }
    }

    #[TestWith(['<image xlink:href="https://example.test/other.png"/>'])]
    #[TestWith(['<image xlink:href="data:image/svg+xml;base64,PHN2Zy8+"/>'])]
    #[TestWith(['<image xlink:href="data:image/png;base64,invalid"/>'])]
    #[TestWith(['<image xlink:href="PNG" href="https://example.test/other.png"/>'])]
    #[TestWith(['<image xlink:href="PNG" onload="event"/>'])]
    #[TestWith(['<image xlink:href="PNG"><title>image</title></image>'])]
    #[TestWith(['<image xlink:href="PNG"/>', 6])]
    #[TestWith(['<g clip-path="url(https://example.test/other.svg)"/>'])]
    #[TestWith(['<mask id="loop"><rect mask="url(#loop)"/></mask>'])]
    public function testProfileSvgOnlyAcceptsBoundedInlinePngs(string $markup, int $count = 1): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"'
            . ' viewBox="0 0 32 32"><rect width="32" height="32"/>' . str_repeat($markup, $count) . '</svg>';
        $source = str_replace('PNG', PngArtwork::PREFIX . base64_encode(self::picture()), $svg);
        $this->expectException(InvalidArgumentException::class);
        SvgArtwork::clean($source);
    }
}
