<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\StylePack;
use Orbitrary\Analemma\Style\SvgArtwork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class StylePackTest extends TestCase
{
    #[TestWith(['pilot', '#192943'])]
    #[TestWith(['sprout', '#173442'])]
    #[TestWith(['rover', '#122C41'])]
    public function testSampleRoundTripColorsAndStableSelections(string $name, string $outline): void
    {
        $sample = StyleArchive::bundled($name);
        $file = tempnam(sys_get_temp_dir(), 'pack-');
        self::assertIsString($file);
        try {
            file_put_contents($file, StyleArchive::download($sample));
            $pack = StyleArchive::read($file);
            self::assertSame($sample->files, $pack->files);
            foreach (['backgrounds' => 30, 'bodies' => 6, 'faces' => 30, 'props' => 20] as $group => $count) {
                self::assertCount($count, array_unique($pack->group($group)), $group);
                self::assertCount($count, $pack->group($group), $group);
            }
            $svg = $pack->draw('fixture');
            self::assertSame($svg, (new StylePack(array_reverse($pack->files)))->draw('fixture'));
            self::assertNotSame($svg, $pack->draw('different'));
            self::assertStringNotContainsString('var(', $svg);
            self::assertStringContainsString($outline, $svg);
            self::assertSame(5, substr_count($svg, '<svg '));
        } finally {
            unlink($file);
        }
    }

    public function testZipWithEnclosingFolderAndMacMetadata(): void
    {
        $pack = StyleArchive::bundled('pilot');
        $path = tempnam(sys_get_temp_dir(), 'style-');
        self::assertIsString($path);
        try {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($path, ZipArchive::OVERWRITE));
            $zip->addEmptyDir('Pilot');
            $zip->addFromString('Pilot/.DS_Store', 'metadata');
            $zip->addFromString('__MACOSX/Pilot/._.DS_Store', 'metadata');
            foreach ($pack->files as $name => $source) {
                $zip->addFromString('Pilot/' . $name, $source);
            }
            self::assertTrue($zip->close());
            self::assertSame($pack->files, StyleArchive::read($path)->files);
        } finally {
            unlink($path);
        }
    }

    public function testVectorPacksOfferTheSameControlsAndPinEachIndependently(): void
    {
        foreach (['pilot', 'sprout', 'rover'] as $style) {
            $pack = StyleArchive::bundled($style);
            $options = $pack->options();
            self::assertSame([
                'body' => 6, 'face' => 30, 'prop' => 20, 'background' => 30,
                'pose' => 8, 'color1' => 16, 'color2' => 16,
            ], array_map('count', $options));
            $choices = array_map(static fn (array $ids) => $ids[0], $options);
            self::assertSame($pack->draw('before', $choices), $pack->draw('after', $choices));
            foreach ($options as $field => $ids) {
                $variants = [];
                foreach ($ids as $id) {
                    $variants[] = $pack->draw('sample', [$field => $id] + $choices);
                }
                self::assertCount(count($ids), array_unique($variants), "$style/$field");
            }
        }
    }

    public function testRepeatedVariablesMatchAcrossLayersAndVaryIndependently(): void
    {
        $files = array_fill_keys(
            array_keys(StyleArchive::bundled('pilot')->files),
            StylePack::layer('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 50 50">'
                . '<circle r="8" fill="var(--color-1)" stroke="var(--color-2)"/></svg>'),
        );
        $pack = new StylePack($files);
        $pattern = '/fill="(#[a-f\d]+)" stroke="(#[a-f\d]+)"/';
        preg_match_all($pattern, $pack->draw('shared-colors'), $matches);
        self::assertCount(4, $matches[0]);
        self::assertCount(1, array_unique($matches[1]));
        self::assertCount(1, array_unique($matches[2]));

        $pairs = [];
        for ($i = 0; $i < 4096; $i++) {
            if (preg_match($pattern, $pack->draw('color-' . $i), $match) !== 1) {
                self::fail('Both colors must resolve in every portrait.');
            }
            $pairs[$match[1]][$match[2]] = true;
        }
        self::assertCount(16, $pairs);
        foreach ($pairs as $primary => $accents) {
            self::assertCount(16, $accents);
            self::assertArrayHasKey($primary, $accents);
        }
    }

    public function testMinimumCountsAreEnforcedOnIndividualEdits(): void
    {
        $pack = StyleArchive::bundled('pilot');
        foreach (StylePack::MINIMUM as $group => $min) {
            foreach (array_slice(array_keys($pack->group($group)), $min) as $extra) {
                $pack = $pack->update($extra, null);
            }
            $path = array_key_first($pack->group($group));
            self::assertNotNull($path);
            try {
                $pack->update($path, null);
                self::fail('Missing minimum for ' . $group);
            } catch (InvalidArgumentException $error) {
                self::assertSame('error.minimum_' . $group, $error->getMessage());
            }
        }
    }

    public function testUnmarkedStyleLayersNeverReceiveAnAutomaticTransform(): void
    {
        $layer = StylePack::layer('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            . '<g transform="translate(9 5)"><circle r="8" fill="#ace"/></g></svg>');
        $files = array_fill_keys(array_keys(StyleArchive::bundled('pilot')->files), $layer);
        $pack = new StylePack($files);
        self::assertSame(['body', 'face', 'prop', 'background'], array_keys($pack->options()));
        self::assertSame($pack->draw('steady'), $pack->draw('same-art'));
        self::assertSame(4, substr_count($pack->draw('steady'), $layer));

        $accent = $pack->update('props/star.svg', str_replace('#ace', 'var(--color-2)', $layer));
        self::assertSame(['body', 'face', 'prop', 'background', 'color2'], array_keys($accent->options()));
    }

    #[DataProvider('rejectedSvg')]
    public function testRejectsActiveContentAndExternalResources(string $svg): void
    {
        $this->expectException(InvalidArgumentException::class);
        SvgArtwork::clean($svg, true);
    }

    /** @return iterable<string,array{string}> */
    public static function rejectedSvg(): iterable
    {
        $start = '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12">';
        $rect = '<rect width="12" height="12"/>';
        yield 'non square' => [str_replace('height="12"', 'height="13"', $start) . $rect . '</svg>'];
        yield 'malformed' => [$start . $rect];
        yield 'doctype' => ['<!DOCTYPE svg>' . $start . $rect . '</svg>'];
        yield 'script' => [$start . $rect . '<script/></svg>'];
        yield 'external image' => [$start . $rect . '<image href="https://example.test/a.png"/></svg>'];
        yield 'event' => [$start . '<path d="M1 1" onclick="event"/></svg>'];
        yield 'foreign element' => [$start . $rect . '<foreignObject/></svg>'];
        yield 'foreign paint' => [$start . '<path fill="url(https://example.test/external.svg)"/></svg>'];
        yield 'unknown token' => [$start . '<path fill="var(--color-3)"/></svg>'];
        yield 'unknown pose' => [$start . '<g data-pose="torso">' . $rect . '</g></svg>'];
        yield 'pose on shape' => [$start . '<circle data-pose="face" r="2"/></svg>'];
        yield 'double transform' => [$start . '<g data-pose="head" transform="scale(2)">' . $rect . '</g></svg>'];
    }

    /** @return iterable<array{string,string}> */
    public static function rejectedArchives(): iterable
    {
        yield ['../nested.svg', 'invalid'];
        yield ['backgrounds/asset.png', 'invalid'];
        yield ['faces/test.svg', '<broken>'];
        yield ['props/empty.svg', str_repeat(' ', StylePack::MAX_FILE + 1)];
    }

    #[DataProvider('rejectedArchives')]
    public function testInvalidArchiveIsRejected(string $entry, string $data): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pack-');
        self::assertIsString($file);
        try {
            $zip = new ZipArchive();
            self::assertTrue($zip->open($file, ZipArchive::OVERWRITE));
            self::assertTrue($zip->addFromString($entry, $data));
            self::assertTrue($zip->close());
            $this->expectException(InvalidArgumentException::class);
            StyleArchive::read($file);
        } finally {
            unlink($file);
        }
    }
}
