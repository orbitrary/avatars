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
    public function testTheAutomaticPortraitIsStable(): void
    {
        $portrait = AvatarCatalog::svg('sample-0');

        self::assertSame($portrait, Avatar::svg('sample-0'));
        self::assertSame(
            'c6c12278e07f49032866b6d83e159f9a115000da2f6f9c29ea6f3075f5967524',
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
