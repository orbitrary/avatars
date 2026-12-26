<?php

declare(strict_types=1);

namespace Orbitrary\Analemma\Tests;

use DOMDocument;
use InvalidArgumentException;
use Orbitrary\Comet\Avatar;
use Orbitrary\Comet\AvatarCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AvatarCatalogTest extends TestCase
{
    public function testCometCatalogueSize(): void
    {
        $choices = AvatarCatalog::options();
        self::assertCount(30, $choices['face']);
        self::assertCount(30, $choices['pattern']);
        self::assertCount(20, $choices['scarf']);
    }

    public function testTheAutomaticPortraitIsStable(): void
    {
        $portrait = AvatarCatalog::svg('sample-0');

        self::assertSame($portrait, Avatar::svg('sample-0'));
        self::assertSame(
            'db4051ebf65559944db717291b1cce27fff6dd35d1eb577ad970a25c13c7923c',
            hash('sha256', $portrait),
        );
    }

    public function testTheSeedIsNeverPartOfTheSvg(): void
    {
        $seed = '<text id="a-synthetic-seed">Example</text>';

        self::assertStringNotContainsString($seed, AvatarCatalog::svg($seed));
    }

    /** @param list<string> $ids */
    #[DataProvider('catalogFields')]
    public function testEachChoiceProducesDistinctValidArtwork(string $field, array $ids): void
    {
        $svg = new DOMDocument();
        $seen = [];

        foreach ($ids as $id) {
            $portrait = AvatarCatalog::svg('catalog-check', [$field => $id]);
            self::assertTrue($svg->loadXML($portrait), $id);
            self::assertSame('0 0 768 768', $svg->documentElement?->getAttribute('viewBox'), $id);
            $seen[$portrait] = true;
        }

        self::assertCount(count($ids), $seen);
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function catalogFields(): iterable
    {
        foreach (AvatarCatalog::options() as $field => $labels) {
            yield $field => [$field, array_keys($labels)];
        }
    }

    public function testUnknownChoicesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AvatarCatalog::svg('catalog-check', ['scarf' => 'unknown']);
    }
}
