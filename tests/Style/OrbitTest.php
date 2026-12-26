<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\StylePack;
use Orbitrary\Analemma\Style\SvgArtwork;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class OrbitTest extends TestCase
{
    private static StylePack $pack;

    public static function setUpBeforeClass(): void
    {
        self::$pack = StyleArchive::bundled('orbit');
    }

    public function testTheWholeCrewSurvivesAnArchiveRoundTrip(): void
    {
        $pack = self::$pack;
        self::assertSame([
            'face' => 20, 'body' => 12, 'visor' => 8, 'prop' => 13, 'special' => 5,
            'background' => 30, 'pose' => 2, 'color1' => 16, 'color2' => 16,
        ], array_map('count', $pack->options()));
        foreach ($pack->minimum() as $group => $min) {
            $files = $pack->group($group);
            self::assertGreaterThanOrEqual($min, count($files));
            $unique = in_array($group, ['primary', 'secondary'], true) ? 6 : count($files);
            self::assertCount($unique, array_unique($files), $group);
        }
        $zip = StyleArchive::download($pack);
        self::assertLessThanOrEqual(StyleArchive::MAX_UPLOAD, strlen($zip));
        $path = tempnam(sys_get_temp_dir(), 'orbit-');
        self::assertIsString($path);
        try {
            file_put_contents($path, $zip);
            $copy = StyleArchive::read($path);
            self::assertSame($pack->files, $copy->files);
            self::assertSame($pack->draw('round-trip'), $copy->draw('round-trip'));
        } finally {
            unlink($path);
        }
    }

    public function testGraphiteSuitsRetainBothPaintAreas(): void
    {
        $files = self::$pack->files;
        foreach (['apollo', 'atlas', 'beacon', 'lynx', 'swift', 'viper'] as $suit) {
            self::assertNotSame($files["bodies/$suit.png"], $files["bodies/$suit-graphite.png"]);
            foreach (['primary', 'secondary'] as $mask) {
                self::assertSame($files["$mask/$suit.png"], $files["$mask/$suit-graphite.png"]);
            }
        }
    }

    public function testEachControlCanBePinnedIndependently(): void
    {
        $pack = self::$pack;
        $pins = ['visor' => 'clear'] + array_map(static fn (array $ids) => $ids[0], $pack->options());
        self::assertSame($pack->draw('one', $pins), $pack->draw('two', $pins));
        self::assertSame($pack->draw('one'), (new StylePack(array_reverse($pack->files)))->draw('one'));
        foreach ($pack->options() as $name => $ids) {
            $images = [];
            foreach ($ids as $id) {
                $svg = $pack->draw('test', [$name => $id] + $pins);
                self::assertStringNotContainsString('var(', $svg);
                $images[] = hash('sha256', $svg);
            }
            self::assertCount(count($ids), array_unique($images), $name);
        }
    }

    public function testAllSuitsHaveTheSameEightVisorModesAndOneOptionalHand(): void
    {
        $pack = self::$pack;
        $options = $pack->options();
        $seen = [];
        foreach ($options['body'] as $suit) {
            foreach ($options['visor'] as $visor) {
                $pins = [
                    'body' => $suit, 'visor' => $visor, 'prop' => 'none', 'special' => 'scarf', 'face' => 'comet',
                ];
                $svg = $pack->draw('visor', $pins);
                $seen[] = hash('sha256', $svg);
                self::assertSame(4, substr_count($svg, 'data:image/png;base64,'), "$suit / $visor");
                self::assertTrue(str_contains($svg, $pack->files['faces/comet.png']), "$suit / $visor");
                $withHand = $pack->draw('visor', ['prop' => 'crystal'] + $pins);
                self::assertSame(5, substr_count($withHand, 'data:image/png;base64,'));
            }
        }
        self::assertCount(96, array_unique($seen));
    }

    public function testSeedFallbacksAndIndependentColors(): void
    {
        $pack = self::$pack;
        $seed = 'private@example.test';
        $svg = $pack->draw($seed);
        self::assertSame($svg, $pack->draw($seed, ['visor' => 'gone', 'face' => 'gone', 'prop' => 'gone']));
        self::assertStringNotContainsString($seed, $svg);
        foreach (['gold', 'mint'] as $accent) {
            $image = $pack->draw($seed, ['color1' => 'mint', 'color2' => $accent]);
            self::assertStringContainsString('fill="#18ab94" mask="url(#primary)"', $image);
            $color = StylePack::COLORS[$accent];
            self::assertStringContainsString('fill="' . $color . '" mask="url(#secondary)"', $image);
        }
    }

    #[TestWith(['faces/test.png', 'not a PNG'])]
    #[TestWith(['bodies/lynx.png', '<svg/>'])]
    #[TestWith(['bodies/lynx.png', null])]
    #[TestWith(['primary/lynx.png', null])]
    #[TestWith(['frames/lynx.svg', null])]
    #[TestWith(['visors/clear.svg', null])]
    #[TestWith(['visors/bare.svg', 'svg'])]
    #[TestWith(['specials/none.svg', 'svg'])]
    #[TestWith(['faces/mixed.svg', 'svg'])]
    #[TestWith(['frames/lynx.svg', 'svg'])]
    public function testRejectsBrokenPacks(string $name, ?string $layer): void
    {
        $source = $layer === 'svg' ? self::$pack->files['backgrounds/earth.svg'] : $layer;
        $this->expectException(InvalidArgumentException::class);
        self::$pack->update($name, $source);
    }

    #[TestWith(['viewBox="0 0 1024 1024"', 'viewBox="0 0 512 512"'])]
    #[TestWith(['id="guides"', 'id="guides" transform="translate(40 50)"'])]
    #[TestWith(['id="glass"', 'id="glass" transform="scale(2)"'])]
    #[TestWith(['id="collar" d="M', 'id="collar" d="M0 0LQ'])]
    #[TestWith(['id="glass" d="M', 'id="glass" d="M0 0C2 4 5L'])]
    public function testRejectsMisalignedOrIncompleteGuides(string $original, string $replacement): void
    {
        $name = 'frames/lynx.svg';
        $source = str_replace($original, $replacement, self::$pack->files[$name]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('error.frame');
        self::$pack->update($name, $source);
    }

    public function testAProfileMayReuseOrbitButUploadedSvgLayersCannotEmbedOtherImages(): void
    {
        $svg = self::$pack->draw('fixture', ['face' => 'comet', 'visor' => 'clear', 'prop' => 'espresso']);
        self::assertStringContainsString('data:image/png;base64,', SvgArtwork::clean($svg));
        $this->expectException(InvalidArgumentException::class);
        SvgArtwork::clean($svg, true);
    }
}
