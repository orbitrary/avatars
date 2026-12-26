<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests\Style;

use InvalidArgumentException;
use Orbitrary\Analemma\Style\StyleArchive;
use Orbitrary\Analemma\Style\StylePack;
use Orbitrary\Analemma\Style\SvgArtwork;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class StylePackTest extends TestCase
{
    public function testSampleRoundTripColorsAndStableSelections(): void
    {
        $sample = StyleArchive::sample();
        $file = tempnam(sys_get_temp_dir(), 'pack-');
        self::assertIsString($file);
        try {
            file_put_contents($file, StyleArchive::download($sample));
            $pack = StyleArchive::read($file);
            self::assertSame($sample->files, $pack->files);
            foreach (StylePack::MINIMUM as $group => $min) {
                self::assertGreaterThanOrEqual($min, count($pack->group($group)));
            }
            $svg = $pack->draw('fixture');
            self::assertSame($svg, (new StylePack(array_reverse($pack->files)))->draw('fixture'));
            self::assertNotSame($svg, $pack->draw('different'));
            self::assertStringNotContainsString('var(', $svg);
            self::assertStringContainsString('#192943', $svg);
            self::assertSame(5, substr_count($svg, '<svg '));
        } finally {
            unlink($file);
        }
    }

    public function testZipWithEnclosingFolderAndMacMetadata(): void
    {
        $pack = StyleArchive::sample();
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

    public function testRepeatedVariablesMatchAcrossLayersAndVaryIndependently(): void
    {
        $files = array_fill_keys(
            array_keys(StyleArchive::sample()->files),
            StylePack::layer('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 50 50">'
                . '<circle r="8" fill="var(--color-1)" stroke="var(--color-2)"/></svg>'),
        );
        $pack = new StylePack($files);
        $pairs = [];
        for ($i = 0; $i < 25; $i++) {
            $svg = $pack->draw('color-' . $i);
            preg_match_all('/fill="(#[a-f\d]+)" stroke="(#[a-f\d]+)"/', $svg, $matches);
            self::assertCount(4, $matches[0]);
            self::assertCount(1, array_unique($matches[1]));
            self::assertCount(1, array_unique($matches[2]));
            $pairs[$matches[1][0]][$matches[2][0]] = true;
        }
        self::assertGreaterThan(1, count($pairs));
        self::assertGreaterThan(1, max(array_map('count', $pairs)));
    }

    public function testMinimumCountsAreEnforcedOnIndividualEdits(): void
    {
        $pack = StyleArchive::sample();
        foreach (StylePack::MINIMUM as $group => $min) {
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
